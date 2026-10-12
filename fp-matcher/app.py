"""
Small fingerprint matching service for the ZPIS Laravel backend.

POST /identify
  { "probe": "<base64 PNG>", "candidates": [ {"id": 12, "samples": ["<base64 PNG>", ...]}, ... ] }
-> { "matched": true, "id": 12, "score": 87.5 }   or   { "matched": false }

Settings (environment variables):
  MATCHER_TOKEN        REQUIRED. Requests must send "Authorization: Bearer <token>".
                       Without it every /identify request is refused (503).
                       Local testing only: ALLOW_NO_TOKEN=1 turns the check off.
  MIN_INLIERS          matched keypoints needed to accept a match (default 15; higher = stricter)
  PORT                 default 5000
  HOST                 default 127.0.0.1 (keep it that way; only Laravel should reach this service)
  THREADS              worker threads of the production server (default 2)
  MAX_REQUEST_MB       largest request body accepted (default 64)
  MAX_IMAGE_SIDE       largest image width or height in pixels (default 2000)
  MAX_IMAGE_PIXELS     largest image area in pixels (default 4000000)
  MAX_IMAGE_KB         largest single decoded image file (default 1024)
  MAX_CANDIDATES       most people per request (default 500)
  MAX_SAMPLES          most samples per person (default 10)
"""
import os

# Backstop: make OpenCV itself refuse huge images (must be set before cv2 is imported)
os.environ.setdefault("OPENCV_IO_MAX_IMAGE_PIXELS", str(int(os.environ.get("MAX_IMAGE_PIXELS", "4000000"))))

import base64
import hmac
import logging
import struct

import cv2
import numpy as np
from flask import Flask, jsonify, request

app = Flask(__name__)
log = logging.getLogger("fp-matcher")
logging.basicConfig(level=logging.INFO)

TOKEN = os.environ.get("MATCHER_TOKEN", "").strip()
ALLOW_NO_TOKEN = os.environ.get("ALLOW_NO_TOKEN", "") == "1"
MIN_INLIERS = int(os.environ.get("MIN_INLIERS", "15"))
FULL_SCORE_INLIERS = 40  # this many inliers (or more) = score 100

MAX_IMAGE_SIDE = int(os.environ.get("MAX_IMAGE_SIDE", "2000"))
MAX_IMAGE_PIXELS = int(os.environ.get("MAX_IMAGE_PIXELS", "4000000"))
MAX_IMAGE_BYTES = int(os.environ.get("MAX_IMAGE_KB", "1024")) * 1024
MAX_CANDIDATES = int(os.environ.get("MAX_CANDIDATES", "500"))
MAX_SAMPLES = int(os.environ.get("MAX_SAMPLES", "10"))

# Flask refuses bigger request bodies with HTTP 413 before reading them
app.config["MAX_CONTENT_LENGTH"] = int(os.environ.get("MAX_REQUEST_MB", "64")) * 1024 * 1024

PNG_SIGNATURE = b"\x89PNG\r\n\x1a\n"

_sift = cv2.SIFT_create(nfeatures=800)
_clahe = cv2.createCLAHE(clipLimit=3.0, tileGridSize=(8, 8))
_matcher = cv2.BFMatcher(cv2.NORM_L2)


def decode_b64(value):
    """Tolerant base64 decode: accepts data: URLs, base64url, whitespace and missing '=' padding."""
    if not isinstance(value, str):
        raise ValueError("not a string")
    if value.startswith("data:"):
        value = value.split(",", 1)[-1]
    value = "".join(value.split()).replace("-", "+").replace("_", "/")
    value += "=" * (-len(value) % 4)
    return base64.b64decode(value)


def png_size_ok(raw):
    """Read width/height from the PNG header BEFORE decoding, so a tiny file that
    expands to a gigantic image (a "decompression bomb") is rejected cheaply."""
    if len(raw) > MAX_IMAGE_BYTES or len(raw) < 33 or not raw.startswith(PNG_SIGNATURE):
        return False
    if raw[12:16] != b"IHDR":
        return False
    width, height = struct.unpack(">II", raw[16:24])
    return 0 < width <= MAX_IMAGE_SIDE and 0 < height <= MAX_IMAGE_SIDE and width * height <= MAX_IMAGE_PIXELS


def extract(b64_png):
    """base64 PNG -> (keypoints, descriptors) or None if the image is unusable."""
    try:
        raw = decode_b64(b64_png)
        if not png_size_ok(raw):
            log.warning("image refused: not a PNG, or too large (bytes=%s)", len(raw))
            return None
        img = cv2.imdecode(np.frombuffer(raw, np.uint8), cv2.IMREAD_GRAYSCALE)
    except Exception as exc:
        log.warning("could not decode image: %s", exc)
        return None
    if img is None or min(img.shape) < 32:
        log.warning("image is empty or too small")
        return None

    # normalise size and contrast so different scans are comparable
    scale = 400.0 / max(img.shape)
    img = cv2.resize(img, None, fx=scale, fy=scale, interpolation=cv2.INTER_AREA)
    img = _clahe.apply(img)

    kps, desc = _sift.detectAndCompute(img, None)
    if desc is None or len(kps) < 8:
        return None
    return kps, desc


def inliers(a, b):
    """Number of keypoints that agree on one rotation/shift/scale between two prints."""
    kp1, d1 = a
    kp2, d2 = b
    try:
        pairs = _matcher.knnMatch(d1, d2, k=2)
    except cv2.error:
        return 0
    good = [p[0] for p in pairs if len(p) == 2 and p[0].distance < 0.75 * p[1].distance]
    if len(good) < 8:
        return 0
    src = np.float32([kp1[m.queryIdx].pt for m in good])
    dst = np.float32([kp2[m.trainIdx].pt for m in good])
    try:
        matrix, mask = cv2.estimateAffinePartial2D(src, dst, method=cv2.RANSAC, ransacReprojThreshold=6.0)
    except cv2.error:
        return 0
    return int(mask.sum()) if mask is not None else 0


def authorized():
    """True when the request carries the right bearer token (constant-time compare)."""
    sent = request.headers.get("Authorization", "").encode("utf-8", "ignore")
    return hmac.compare_digest(sent, f"Bearer {TOKEN}".encode("utf-8"))


@app.errorhandler(413)
def too_large(_):
    return jsonify(error="request too large"), 413


@app.get("/health")
def health():
    return jsonify(status="ok")


@app.post("/identify")
def identify():
    # Fail closed: no token configured = the service refuses to work (unless explicitly allowed for local tests)
    if not TOKEN and not ALLOW_NO_TOKEN:
        log.error("MATCHER_TOKEN is not set: refusing all requests. Set it, or ALLOW_NO_TOKEN=1 for local testing only.")
        return jsonify(error="matcher is not configured"), 503

    if TOKEN and not authorized():
        log.warning("rejected request: wrong or missing bearer token")
        return jsonify(error="unauthorized"), 401

    body = request.get_json(silent=True)
    if not isinstance(body, dict):
        return jsonify(error="invalid request"), 400

    candidates = body.get("candidates", [])
    if not isinstance(candidates, list) or len(candidates) > MAX_CANDIDATES:
        return jsonify(error="too many candidates"), 422

    probe = extract(body.get("probe", ""))
    if probe is None:
        return jsonify(error="probe image is not usable"), 422

    best_id, best = None, 0
    for cand in candidates:
        if not isinstance(cand, dict) or not isinstance(cand.get("id"), int):
            continue
        samples = cand.get("samples", [])
        if not isinstance(samples, list) or len(samples) > MAX_SAMPLES:
            continue
        for sample in samples:
            feats = extract(sample)
            if feats is None:
                continue
            n = inliers(probe, feats)
            if n > best:
                best_id, best = cand["id"], n

    log.info("identify: best_inliers=%s (need %s)", best, MIN_INLIERS)
    if best_id is None or best < MIN_INLIERS:
        return jsonify(matched=False, best_inliers=best)

    return jsonify(matched=True, id=best_id, score=round(min(100.0, best * 100.0 / FULL_SCORE_INLIERS), 1))


if __name__ == "__main__":
    host = os.environ.get("HOST", "127.0.0.1")
    port = int(os.environ.get("PORT", "5000"))

    if not TOKEN and not ALLOW_NO_TOKEN:
        log.error("MATCHER_TOKEN is not set. The service will refuse every /identify request until you set it.")

    try:
        from waitress import serve  # production-grade server
    except ImportError:
        log.warning("waitress is not installed (pip install -r requirements.txt): using Flask's development server.")
        app.run(host=host, port=port)
    else:
        log.info("serving on http://%s:%s with waitress", host, port)
        serve(app, host=host, port=port, threads=int(os.environ.get("THREADS", "2")),
              max_request_body_size=app.config["MAX_CONTENT_LENGTH"])