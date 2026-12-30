use std::env;
use std::io::Write;
use std::process::{Command, Stdio};
use std::sync::Arc;
use std::time::Instant;

use axum::extract::{DefaultBodyLimit, Multipart, State};
use axum::http::{HeaderMap, StatusCode};
use axum::response::{IntoResponse, Response};
use axum::routing::{get, post};
use axum::{Json, Router};
use serde::Serialize;
use tinyasr::{Models, Transcription, SAMPLE_RATE};
use tokio::sync::Semaphore;

struct AppState {
    models: Arc<Models>,
    semaphore: Arc<Semaphore>,
    max_concurrency: usize,
    default_lang: String,
    default_beam: usize,
    api_key: Option<String>,
}

#[derive(Serialize)]
struct HealthResponse {
    status: &'static str,
    version: u32,
    langs: Vec<String>,
    max_concurrency: usize,
    available_permits: usize,
}

#[derive(Serialize)]
struct SegmentDto {
    text: String,
    start: f32,
    end: f32,
    join: bool,
}

#[derive(Serialize)]
struct TranscribeResponse {
    text: String,
    language: String,
    duration_s: f64,
    processing_ms: f64,
    segments: Vec<SegmentDto>,
}

#[derive(Serialize)]
struct ErrorResponse {
    error: String,
}

fn json_error(status: StatusCode, msg: impl Into<String>) -> Response {
    (status, Json(ErrorResponse { error: msg.into() })).into_response()
}

fn check_auth(headers: &HeaderMap, expected: &Option<String>) -> bool {
    let Some(secret) = expected.as_deref() else {
        return true;
    };
    let Some(value) = headers.get("authorization").and_then(|v| v.to_str().ok()) else {
        return false;
    };
    value.strip_prefix("Bearer ").is_some_and(|tok| tok == secret)
}

/// Fast path for 16 kHz mono/stereo WAV (PCM16 or IEEE float32).
fn try_parse_wav_16k_f32(bytes: &[u8]) -> Option<Vec<f32>> {
    if bytes.len() < 12 || &bytes[0..4] != b"RIFF" || &bytes[8..12] != b"WAVE" {
        return None;
    }
    let mut pos = 12usize;
    let mut fmt_tag: Option<u16> = None;
    let mut channels: u16 = 0;
    let mut sample_rate: u32 = 0;
    let mut bits_per_sample: u16 = 0;
    let mut data_slice: Option<&[u8]> = None;

    while pos + 8 <= bytes.len() {
        let id = &bytes[pos..pos + 4];
        let size = u32::from_le_bytes([bytes[pos + 4], bytes[pos + 5], bytes[pos + 6], bytes[pos + 7]]) as usize;
        pos += 8;
        let end = pos.saturating_add(size).min(bytes.len());
        if id == b"fmt " && end - pos >= 16 {
            fmt_tag = Some(u16::from_le_bytes([bytes[pos], bytes[pos + 1]]));
            channels = u16::from_le_bytes([bytes[pos + 2], bytes[pos + 3]]);
            sample_rate = u32::from_le_bytes([bytes[pos + 4], bytes[pos + 5], bytes[pos + 6], bytes[pos + 7]]);
            bits_per_sample = u16::from_le_bytes([bytes[pos + 14], bytes[pos + 15]]);
        } else if id == b"data" {
            data_slice = Some(&bytes[pos..end]);
        }
        pos = end + (size & 1);
    }

    if sample_rate != SAMPLE_RATE || channels == 0 {
        return None;
    }
    let ch = channels as usize;
    let data = data_slice?;
    match (fmt_tag?, bits_per_sample) {
        (3, 32) => {
            let frames = data.len() / (4 * ch);
            let mut out = Vec::with_capacity(frames);
            for f in 0..frames {
                let mut sum = 0.0f32;
                for c in 0..ch {
                    let o = (f * ch + c) * 4;
                    sum += f32::from_le_bytes([data[o], data[o + 1], data[o + 2], data[o + 3]]);
                }
                out.push(sum / ch as f32);
            }
            Some(out)
        }
        (1, 16) => {
            let frames = data.len() / (2 * ch);
            let mut out = Vec::with_capacity(frames);
            for f in 0..frames {
                let mut sum = 0.0f32;
                for c in 0..ch {
                    let o = (f * ch + c) * 2;
                    sum += i16::from_le_bytes([data[o], data[o + 1]]) as f32 / 32768.0;
                }
                out.push(sum / ch as f32);
            }
            Some(out)
        }
        _ => None,
    }
}

/// Fallback decoder via ffmpeg for MP3/OGG/M4A/Opus or non-16kHz WAV.
fn decode_with_ffmpeg(bytes: &[u8]) -> Result<Vec<f32>, String> {
    let mut child = Command::new("ffmpeg")
        .args([
            "-hide_banner",
            "-loglevel",
            "error",
            "-i",
            "pipe:0",
            "-ar",
            "16000",
            "-ac",
            "1",
            "-f",
            "f32le",
            "pipe:1",
        ])
        .stdin(Stdio::piped())
        .stdout(Stdio::piped())
        .stderr(Stdio::piped())
        .spawn()
        .map_err(|e| format!("failed to spawn ffmpeg (install ffmpeg for non-16kHz WAV inputs): {e}"))?;

    if let Some(mut stdin) = child.stdin.take() {
        stdin.write_all(bytes).map_err(|e| format!("ffmpeg stdin error: {e}"))?;
    }

    let output = child.wait_with_output().map_err(|e| format!("ffmpeg wait error: {e}"))?;
    if !output.status.success() {
        let stderr = String::from_utf8_lossy(&output.stderr);
        return Err(format!("ffmpeg failed: {}", stderr.trim()));
    }

    let mut samples = Vec::with_capacity(output.stdout.len() / 4);
    for chunk in output.stdout.chunks_exact(4) {
        samples.push(f32::from_le_bytes([chunk[0], chunk[1], chunk[2], chunk[3]]));
    }
    Ok(samples)
}

async fn health(State(state): State<Arc<AppState>>) -> Json<HealthResponse> {
    Json(HealthResponse {
        status: "ok",
        version: tinyasr::version(),
        langs: state.models.langs().into_iter().map(|s| s.to_string()).collect(),
        max_concurrency: state.max_concurrency,
        available_permits: state.semaphore.available_permits(),
    })
}

async fn transcribe(
    State(state): State<Arc<AppState>>,
    headers: HeaderMap,
    mut multipart: Multipart,
) -> Response {
    if !check_auth(&headers, &state.api_key) {
        return json_error(StatusCode::UNAUTHORIZED, "invalid or missing bearer token");
    }

    let mut audio_bytes: Option<Vec<u8>> = None;
    let mut lang = state.default_lang.clone();
    let mut beam = state.default_beam;
    let mut context: Option<String> = None;

    while let Ok(Some(field)) = multipart.next_field().await {
        let name = field.name().unwrap_or("").to_string();
        match name.as_str() {
            "file" => match field.bytes().await {
                Ok(b) => audio_bytes = Some(b.to_vec()),
                Err(e) => return json_error(StatusCode::BAD_REQUEST, format!("failed to read file: {e}")),
            },
            "language" => {
                if let Ok(v) = field.text().await {
                    let v = v.trim();
                    if !v.is_empty() {
                        lang = v.to_string();
                    }
                }
            }
            "beam" => {
                if let Ok(v) = field.text().await {
                    if let Ok(n) = v.trim().parse::<usize>() {
                        beam = n.max(1).min(8);
                    }
                }
            }
            "context" => {
                if let Ok(v) = field.text().await {
                    let v = v.trim();
                    if !v.is_empty() {
                        context = Some(v.to_string());
                    }
                }
            }
            _ => {}
        }
    }

    let Some(bytes) = audio_bytes else {
        return json_error(StatusCode::BAD_REQUEST, "missing multipart field 'file'");
    };

    let permit = match state.semaphore.clone().acquire_owned().await {
        Ok(p) => p,
        Err(_) => return json_error(StatusCode::SERVICE_UNAVAILABLE, "server shutting down"),
    };

    let models = Arc::clone(&state.models);
    let result = tokio::task::spawn_blocking(move || {
        let _permit = permit;
        let t0 = Instant::now();
        let pcm = match try_parse_wav_16k_f32(&bytes) {
            Some(p) => p,
            None => decode_with_ffmpeg(&bytes)?,
        };
        let duration_s = pcm.len() as f64 / SAMPLE_RATE as f64;

        let mut tr = Transcription::new(&models, &lang, beam)?;
        if let Some(ctx) = context.as_deref() {
            tr.set_context(&[(ctx, 1.5)], tinyasr::DEFAULT_CONTEXT_SCORE);
        }

        let mut text = String::new();
        let mut segments = Vec::new();
        let chunk_samples = (SAMPLE_RATE as usize) / 2; // 500ms

        let mut push_piece = |piece: Vec<tinyasr::Word>| {
            for w in piece {
                if !text.is_empty() && !w.join {
                    text.push(' ');
                }
                text.push_str(&w.text);
                segments.push(SegmentDto {
                    text: w.text,
                    start: w.start,
                    end: w.end,
                    join: w.join,
                });
            }
        };

        for chunk in pcm.chunks(chunk_samples) {
            tr.push(chunk);
            while let Some(piece) = tr.next() {
                push_piece(piece);
            }
        }
        tr.finish();
        while let Some(piece) = tr.next() {
            push_piece(piece);
        }

        Ok::<TranscribeResponse, String>(TranscribeResponse {
            text,
            language: lang,
            duration_s,
            processing_ms: t0.elapsed().as_secs_f64() * 1000.0,
            segments,
        })
    })
    .await;

    match result {
        Ok(Ok(resp)) => (StatusCode::OK, Json(resp)).into_response(),
        Ok(Err(err)) => json_error(StatusCode::UNPROCESSABLE_ENTITY, err),
        Err(err) => json_error(StatusCode::INTERNAL_SERVER_ERROR, format!("worker error: {err}")),
    }
}

#[tokio::main]
async fn main() {
    let model_path = env::var("TINYASR_MODEL").unwrap_or_else(|_| "models/fa.tzf".to_string());
    let vad_path = env::var("TINYASR_VAD").unwrap_or_else(|_| "models/silero_vad.onnx".to_string());
    let bind_addr = env::var("TINYASR_BIND").unwrap_or_else(|_| "0.0.0.0:8090".to_string());
    let threads: usize = env::var("TINYASR_THREADS").ok().and_then(|v| v.parse().ok()).unwrap_or(1).max(1);
    let max_concurrency: usize = env::var("TINYASR_MAX_CONCURRENCY")
        .ok()
        .and_then(|v| v.parse().ok())
        .unwrap_or(4)
        .max(1);
    let default_lang = env::var("TINYASR_DEFAULT_LANG").unwrap_or_else(|_| "fa".to_string());
    let default_beam: usize = env::var("TINYASR_DEFAULT_BEAM").ok().and_then(|v| v.parse().ok()).unwrap_or(4).max(1);
    let max_upload_mb: usize = env::var("TINYASR_MAX_UPLOAD_MB").ok().and_then(|v| v.parse().ok()).unwrap_or(100);
    let api_key = env::var("TINYASR_API_KEY").ok().filter(|s| !s.is_empty());

    let mut models = Models::load_file(&model_path, &vad_path).expect("failed to load tinyasr models");
    models.set_threads(threads);

    println!(
        "tinyasr-server ready on http://{bind_addr} | langs={:?} | threads={threads} | max_concurrency={max_concurrency}",
        models.langs()
    );

    let state = Arc::new(AppState {
        models: Arc::new(models),
        semaphore: Arc::new(Semaphore::new(max_concurrency)),
        max_concurrency,
        default_lang,
        default_beam,
        api_key,
    });

    let app = Router::new()
        .route("/health", get(health))
        .route("/transcribe", post(transcribe))
        .layer(DefaultBodyLimit::max(max_upload_mb * 1024 * 1024))
        .with_state(state);

    let listener = tokio::net::TcpListener::bind(&bind_addr).await.expect("failed to bind address");
    axum::serve(listener, app).await.expect("server error");
}
