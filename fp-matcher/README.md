# Fingerprint matcher (for ZPIS)

## Run it (Windows PowerShell; use `python3`/`source venv/bin/activate` on Mac/Linux)
    cd fp-matcher
    python -m venv venv
    venv\Scripts\activate
    pip install -r requirements.txt
    set MATCHER_TOKEN=some-secret
    python app.py

Leave that window open. Check http://127.0.0.1:5000/health shows {"status":"ok"}.

## Laravel .env (backend)
    FINGERPRINT_MATCHER_URL=http://127.0.0.1:5000/identify
    FINGERPRINT_MATCHER_TOKEN=some-secret

(no "# optional" comment on the same line), then: php artisan config:clear

## Tuning
MIN_INLIERS (default 15): raise it if wrong people match, lower it if real matches are missed.
Self-test: python test_service.py
