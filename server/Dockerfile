FROM rust:1.88-slim AS builder

RUN apt-get update && apt-get install -y --no-install-recommends git ca-certificates && rm -rf /var/lib/apt/lists/*

WORKDIR /app
COPY Cargo.toml ./
COPY src ./src

# Sparse clone tinyasr source only (avoids downloading ~1.5 GB of unused language models)
RUN mkdir -p vendor && \
    git clone --depth 1 --filter=blob:none --sparse https://github.com/dkaraush/tinyasr.git vendor/tinyasr && \
    cd vendor/tinyasr && git sparse-checkout set src include

RUN cargo build --release

FROM debian:bookworm-slim

RUN apt-get update && apt-get install -y --no-install-recommends ffmpeg curl ca-certificates && rm -rf /var/lib/apt/lists/*

WORKDIR /app
COPY --from=builder /app/target/release/tinyasr-server /usr/local/bin/tinyasr-server

ARG MODEL_NAME=fa
RUN mkdir -p /app/models && \
    curl -fL "https://raw.githubusercontent.com/dkaraush/tinyasr/main/models/${MODEL_NAME}.tzf.gz" | gzip -d > "/app/models/${MODEL_NAME}.tzf" && \
    curl -fL "https://raw.githubusercontent.com/dkaraush/tinyasr/main/models/silero_vad.onnx.gz" | gzip -d > /app/models/silero_vad.onnx

ENV TINYASR_MODEL=/app/models/fa.tzf \
    TINYASR_VAD=/app/models/silero_vad.onnx \
    TINYASR_BIND=0.0.0.0:8090 \
    TINYASR_THREADS=1 \
    TINYASR_MAX_CONCURRENCY=4 \
    TINYASR_DEFAULT_LANG=fa \
    TINYASR_DEFAULT_BEAM=4

EXPOSE 8090
CMD ["tinyasr-server"]
