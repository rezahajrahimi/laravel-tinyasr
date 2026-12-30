# laravel-tinyasr

پکیج سبک و آماده استفاده برای **Laravel 10 / 11 / 12** جهت تبدیل صوت به متن (Speech-to-Text) با **[tinyasr](https://github.com/dkaraush/tinyasr)** — با پشتیبانی ویژه از زبان **فارسی** (`fa`) و سرور همزمان **Rust (`axum`)** همراه با Docker.

## ویژگی‌ها
- API ساده از طریق Facade (`TinyAsr::transcribe(...)`) و DI (`TinyAsrClient`).
- پردازش غیرهمزمان با **Laravel Queue** (`TranscribeAudioJob` + رویداد `AudioTranscribed`).
- DTOهای `readonly` تمیز (`TranscriptionResult`, `Segment`) همراه با محاسبه `rtf()`.
- دستور `php artisan tinyasr:health` برای بررسی وضعیت سرور.
- میکروسرویس آماده Rust با `Semaphore` برای کنترل همزمانی (`TINYASR_THREADS=1`, `TINYASR_MAX_CONCURRENCY=4`) و پشتیبانی از `ffmpeg` برای MP3/OGG/M4A.

## ۱. راه‌اندازی سرور TinyASR (Docker)
```bash
cd server
docker compose up -d --build
```
برای تغییر مدل (مثلاً دوزبانه انگلیسی-فارسی)، `MODEL_NAME` را در `docker-compose.yml` به `en-fa` تغییر دهید.

## ۲. نصب پکیج در لاراول
```bash
composer require rezahajrahimi/laravel-tinyasr
php artisan vendor:publish --tag=tinyasr-config
```
در `.env`:
```env
TINYASR_BASE_URL=http://127.0.0.1:8090
TINYASR_LANGUAGE=fa
TINYASR_BEAM=4
# TINYASR_API_KEY=your-secret-token
```

تست اتصال:
```bash
php artisan tinyasr:health
```

## ۳. استفاده

### تبدیل همزمان (Sync)
```php
use TinyAsr\Facades\TinyAsr;

$result = TinyAsr::transcribe(storage_path('app/audio/sample.wav'));

echo $result->text;
echo $result->durationSeconds;
echo $result->rtf();
```

### تبدیل با Queue (Async — پیشنهادی برای فایل‌های طولانی)
```php
use TinyAsr\Facades\TinyAsr;

TinyAsr::transcribeAsync(
    filePath: storage_path('app/audio/meeting.mp3'),
    language: 'fa',
    beam: 4,
    context: 'نام برند یا اصطلاحات خاص',
    meta: ['recording_id' => $recording->id],
);
```
سپس در یک Listener برای رویداد `TinyAsr\Events\AudioTranscribed`:
```php
use TinyAsr\Events\AudioTranscribed;

public function handle(AudioTranscribed $event): void
{
    $recordingId = $event->meta['recording_id'] ?? null;
    $text = $event->result->text;
    // ذخیره در دیتابیس یا ارسال با Reverb/Broadcast
}
```

## ۴. تنظیمات پیشنهادی همزمانی (بر اساس بنچمارک)
روی سرور ۸ هسته‌ای با مدل فارسی (`fa.tzf` — حدود 39MB):
- `TINYASR_THREADS=1`
- `TINYASR_MAX_CONCURRENCY=4` تا `6`
- خروجی واقعی: **~15× تا 18× real-time** با مصرف حافظه حدود **~190–280 MiB RAM**.

## ۵. انتشار روی GitHub و استفاده در چند پروژه
قبل از `git push`، نام `rezahajrahimi/laravel-tinyasr` را در `composer.json` و این README با نام کاربری GitHub خود جایگزین کنید.
بعد از push روی GitHub، در هر پروژه لاراولی بدون نیاز به Packagist هم می‌توانید از آن استفاده کنید:
```json
{
    "repositories": [
        {
            "type": "vcs",
            "url": "https://github.com/YOUR_USERNAME/laravel-tinyasr"
        }
    ]
}
```
و سپس:
```bash
composer require YOUR_USERNAME/laravel-tinyasr:dev-main
```

## مجوز
- پکیج لاراول و سرور نمونه: **MIT**
- کتابخانه و مدل‌های `tinyasr`: **Apache-2.0**
