"""
Small fingerprint matching service for the ZPIS Laravel backend.

POST /identify
  { "probe": "<base64 PNG>", "candidates": [ {"id": 12, "samples": ["<base64 PNG>", ...]}, ... ] }
-> { "matched": true, "id": 12, "score": 87.5 }   or   { "matched": false }

Settings (environment variables):
  MATCHER_TOKEN        REQUIRED. Requests must send "Authorization: Bearer <token>".
                       Without it every /identify request is refused (503).
                       Local testing only: ALLOW_NO_TOKEN=1 turns the check off.
  MIN_INLIERS          matched keypoints needed to accept a match (default 12; higher = stricter)
  MIN_MARGIN           the best person must beat the runner-up by this many keypoints (default 4)
  RATIO                descriptor ratio test (default 0.85; lower = stricter)
  DEBUG_DIR            when set, every probe image is saved there (probe_latest.png) so you can SEE what the
                       reader sends. Leave unset in normal use.
  CACHE_SAMPLES        how many enrolled samples to keep analysed in memory (default 2000, ~100 KB each)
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
import hashlib
import hmac
import logging
import struct
import threading
from collections import OrderedDict

import cv2
import numpy as np
from flask import Flask, jsonify, request

app = Flask(__name__)
log = logging.getLogger("fp-matcher")
logging.basicConfig(level=logging.INFO)

TOKEN = os.environ.get("MATCHER_TOKEN", "").strip()
ALLOW_NO_TOKEN = os.environ.get("ALLOW_NO_TOKEN", "") == "1"
MIN_INLIERS = int(os.environ.get("MIN_INLIERS", "12"))
MIN_MARGIN = int(os.environ.get("MIN_MARGIN", "4"))
CACHE_SAMPLES = int(os.environ.get("CACHE_SAMPLES", "2000"))
RATIO = float(os.environ.get("RATIO", "0.85"))
DEBUG_DIR = os.environ.get("DEBUG_DIR", "").strip()
FULL_SCORE_INLIERS = 40  # this many inliers (or more) = score 100

MAX_IMAGE_SIDE = int(os.environ.get("MAX_IMAGE_SIDE", "2000"))
MAX_IMAGE_PIXELS = int(os.environ.get("MAX_IMAGE_PIXELS", "4000000"))
MAX_IMAGE_BYTES = int(os.environ.get("MAX_IMAGE_KB", "1024")) * 1024
MAX_CANDIDATES = int(os.environ.get("MAX_CANDIDATES", "500"))
MAX_SAMPLES = int(os.environ.get("MAX_SAMPLES", "10"))

# Flask refuses bigger request bodies with HTTP 413 before reading them
app.config["MAX_CONTENT_LENGTH"] = int(os.environ.get("MAX_REQUEST_MB", "64")) * 1024 * 1024

PNG_SIGNATURE = b"\x89PNG\r\n\x1a\n"

# OpenCV objects keep internal buffers, so they must NOT be shared between threads
# (the production server handles requests in parallel; sharing them gave random bad scans).
_local = threading.local()


def engines():
    if not hasattr(_local, "sift"):
        _local.sift = cv2.SIFT_create(nfeatures=1500, contrastThreshold=0.01, edgeThreshold=20)
        _local.clahe = cv2.createCLAHE(clipLimit=2.0, tileGridSize=(8, 8))
        _local.matcher = cv2.BFMatcher(cv2.NORM_L2)
    return _local


# Enrolled samples never change, so their analysis is kept and reused between scans.
_cache = OrderedDict()
_cache_lock = threading.Lock()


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


def finger_mask(img):
    """Where the finger is: ridges make the image vary locally, empty glass does not.
    Returns (mask, covered_fraction)."""
    f = img.astype(np.float32)
    mean = cv2.GaussianBlur(f, (0, 0), 6)
    var = cv2.GaussianBlur(f * f, (0, 0), 6) - mean * mean
    std = np.sqrt(np.maximum(var, 0))
    std8 = cv2.normalize(std, None, 0, 255, cv2.NORM_MINMAX).astype(np.uint8)
    _, mask = cv2.threshold(std8, 0, 255, cv2.THRESH_BINARY + cv2.THRESH_OTSU)
    k = cv2.getStructuringElement(cv2.MORPH_ELLIPSE, (15, 15))
    mask = cv2.morphologyEx(mask, cv2.MORPH_CLOSE, k)
    mask = cv2.morphologyEx(mask, cv2.MORPH_OPEN, k)
    covered = float(np.count_nonzero(mask)) / mask.size
    # keep keypoints away from the edge of the finger, where the outline fools the detector
    mask = cv2.erode(mask, cv2.getStructuringElement(cv2.MORPH_ELLIPSE, (9, 9)))
    return mask, covered


def analyse(raw):
    """PNG bytes -> (points, sizes, descriptors) or None if the image is unusable."""
    img = cv2.imdecode(np.frombuffer(raw, np.uint8), cv2.IMREAD_GRAYSCALE)
    if img is None or min(img.shape) < 32:
        log.warning("image is empty or too small")
        return None

    # same size for every scan, so scans from the same reader are comparable
    scale = 400.0 / max(img.shape)
    img = cv2.resize(img, None, fx=scale, fy=scale, interpolation=cv2.INTER_AREA)

    mask, covered = finger_mask(img)
    if covered < 0.12:
        log.warning("no finger found in the image (covered %.0f%%)", covered * 100)
        return None

    # even out light/dark patches (uneven pressure, dry or wet areas), then boost contrast
    f = img.astype(np.float32)
    mean = cv2.GaussianBlur(f, (0, 0), 10)
    std = np.sqrt(np.maximum(cv2.GaussianBlur((f - mean) ** 2, (0, 0), 10), 1.0))
    norm = np.clip((f - mean) / std * 40.0 + 128.0, 0, 255).astype(np.uint8)
    norm = engines().clahe.apply(norm)

    kps, desc = engines().sift.detectAndCompute(norm, mask)
    if desc is None or len(kps) < 8:
        log.warning("not enough detail in the image (%s keypoints)", 0 if desc is None else len(kps))
        return None

    pts = np.float32([k.pt for k in kps])
    sizes = np.float32([k.size for k in kps])
    return pts, sizes, np.clip(np.rint(desc), 0, 255).astype(np.uint8)


def extract(b64_png):
    """base64 PNG -> features, or None. Results are cached by content."""
    if not isinstance(b64_png, str):
        return None
    key = hashlib.sha1(b64_png.encode("ascii", "ignore")).digest()
    with _cache_lock:
        hit = _cache.get(key)
        if hit is not None:
            _cache.move_to_end(key)
            return hit

    try:
        raw = decode_b64(b64_png)
        if not png_size_ok(raw):
            log.warning("image refused: not a PNG, or too large (bytes=%s)", len(raw))
            return None
        feats = analyse(raw)
    except Exception as exc:
        log.warning("could not decode image: %s", exc)
        return None

    if feats is not None and CACHE_SAMPLES > 0:
        with _cache_lock:
            _cache[key] = feats
            while len(_cache) > CACHE_SAMPLES:
                _cache.popitem(last=False)
    return feats


def inliers(a, b):
    """Number of keypoints that agree on one rotation/shift between two prints.
    Both prints come from the same reader, so the size must stay about the same;
    matches that need a big zoom are coincidences and are thrown away."""
    pts1, sizes1, d1 = a
    pts2, sizes2, d2 = b
    try:
        pairs = engines().matcher.knnMatch(d1.astype(np.float32), d2.astype(np.float32), k=2)
    except cv2.error:
        return 0

    good = []
    for p in pairs:
        if len(p) < 2 or p[0].distance >= RATIO * p[1].distance:
            continue
        ratio = sizes2[p[0].trainIdx] / max(sizes1[p[0].queryIdx], 1e-3)
        if 0.7 <= ratio <= 1.43:
            good.append(p[0])
    if len(good) < 6:
        return 0

    src = np.float32([pts1[m.queryIdx] for m in good])
    dst = np.float32([pts2[m.trainIdx] for m in good])
    try:
        matrix, mask = cv2.estimateAffinePartial2D(
            src, dst, method=cv2.RANSAC, ransacReprojThreshold=5.0, maxIters=2000, confidence=0.995
        )
    except cv2.error:
        return 0
    if matrix is None or mask is None:
        return 0

    zoom = float(np.hypot(matrix[0, 0], matrix[1, 0]))
    if not 0.85 <= zoom <= 1.18:
        return 0
    # a finger is never placed upside down or sideways on the same reader: refuse wild rotations
    angle = abs(float(np.degrees(np.arctan2(matrix[1, 0], matrix[0, 0]))))
    if angle > 50:
        return 0
    return int(mask.sum())


def save_debug_probe(b64_png):
    """Only when DEBUG_DIR is set: keep the last scan the reader sent, to look at it."""
    if not DEBUG_DIR:
        return
    try:
        os.makedirs(DEBUG_DIR, exist_ok=True)
        with open(os.path.join(DEBUG_DIR, "probe_latest.png"), "wb") as fh:
            fh.write(decode_b64(b64_png))
    except Exception as exc:
        log.warning("could not save debug probe: %s", exc)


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

    save_debug_probe(body.get("probe", ""))
    probe = extract(body.get("probe", ""))
    if probe is None:
        return jsonify(error="probe image is not usable"), 422

    # best score of every person (their best sample counts)
    scores = {}
    for cand in candidates:
        if not isinstance(cand, dict) or not isinstance(cand.get("id"), int):
            continue
        samples = cand.get("samples", [])
        if not isinstance(samples, list) or len(samples) > MAX_SAMPLES:
            continue
        person_best = 0
        for sample in samples:
            feats = extract(sample)
            if feats is None:
                continue
            person_best = max(person_best, inliers(probe, feats))
        scores[cand["id"]] = person_best

    ranked = sorted(scores.items(), key=lambda item: item[1], reverse=True)
    best_id, best = ranked[0] if ranked else (None, 0)
    runner_up = ranked[1][1] if len(ranked) > 1 else 0

    log.info("identify: best_inliers=%s runner_up=%s (need %s, lead of %s)", best, runner_up, MIN_INLIERS, MIN_MARGIN)
    if best_id is None or best < MIN_INLIERS:
        return jsonify(matched=False, best_inliers=best)

    # Two people scoring almost the same is a doubtful result: better to scan again than to clock the wrong person
    if best - runner_up < MIN_MARGIN:
        log.warning("identify: result refused, too close to another person (%s vs %s)", best, runner_up)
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