# Fingerprint matcher (for ZPIS)

## Run it (Windows PowerShell; use `python3`/`source venv/bin/activate` on Mac/Linux)
    cd fp-matcher
    python -m venv venv
    venv\Scripts\activate
    pip install -r requirements.txt
    set MATCHER_TOKEN=a-long-random-secret
    python app.py

Leave that window open. Check http://127.0.0.1:5000/health shows {"status":"ok"}.

`MATCHER_TOKEN` is REQUIRED. Without it the service refuses every scan (HTTP 503).
Generate a token with: `php -r "echo bin2hex(random_bytes(24));"`
(For a quick local test only, `set ALLOW_NO_TOKEN=1` turns the check off. Never do this on a real system.)

The service listens on 127.0.0.1 only, so just the Laravel app on the same computer can reach it.
Do not change HOST to 0.0.0.0 unless the port is firewalled.

## Laravel .env (backend)
    FINGERPRINT_MATCHER_URL=http://127.0.0.1:5000/identify
    FINGERPRINT_MATCHER_TOKEN=a-long-random-secret

The token must be the same value as MATCHER_TOKEN above.
(no "# optional" comment on the same line), then: php artisan config:clear

## Limits (protect the service from abuse)
Images must be PNG files. Anything else, or any image bigger than the limits, is refused
before it is decoded, so a tiny "decompression bomb" file cannot use up the memory.

| Setting            | Default  | Meaning                                   |
|--------------------|----------|-------------------------------------------|
| MAX_REQUEST_MB     | 64       | largest request body                      |
| MAX_IMAGE_SIDE     | 2000     | largest image width or height (pixels)    |
| MAX_IMAGE_PIXELS   | 4000000  | largest image area (pixels)               |
| MAX_IMAGE_KB       | 1024     | largest single image file                 |
| MAX_CANDIDATES     | 500      | most people in one request                |
| MAX_SAMPLES        | 10       | most samples per person                   |
| THREADS            | 2        | requests handled at the same time         |

The service runs on waitress (a production web server), not Flask's development server.

## Tuning
MIN_INLIERS (default 15): raise it if wrong people match, lower it if real matches are missed.
Self-test: python test_service.py