"""
Small fingerprint matching service for the ZPIS Laravel backend.

POST /identify
  { "probe": "<base64 PNG>", "candidates": [ {"id": 12, "samples": ["<base64 PNG>", ...]}, ... ] }
-> { "matched": true, "id": 12, "score": 87.5 }   or   { "matched": false }

Settings (environment variables, all optional):
  MATCHER_TOKEN        if set, requests must send "Authorization: Bearer <token>"
  MIN_INLIERS          matched keypoints needed to accept a match (default 15; higher = stricter)
  PORT                 default 5000
"""
import base64
import hmac
import logging
import os

import cv2
import numpy as np
from flask import Flask, jsonify, request

app = Flask(__name__)
log = logging.getLogger("fp-matcher")
logging.basicConfig(level=logging.INFO)

TOKEN = os.environ.get("MATCHER_TOKEN", "").strip()
MIN_INLIERS = int(os.environ.get("MIN_INLIERS", "15"))
FULL_SCORE_INLIERS = 40  # this many inliers (or more) = score 100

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


def extract(b64_png):
    """base64 PNG -> (keypoints, descriptors) or None if the image is unusable."""
    try:
        raw = decode_b64(b64_png)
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


@app.get("/health")
def health():
    return jsonify(status="ok")


@app.post("/identify")
def identify():
    if TOKEN and not hmac.compare_digest(request.headers.get("Authorization", ""), f"Bearer {TOKEN}"):
        log.warning("rejected request: wrong or missing bearer token")
        return jsonify(error="unauthorized"), 401

    body = request.get_json(silent=True) or {}
    probe = extract(body.get("probe", ""))
    if probe is None:
        return jsonify(error="probe image is not usable"), 422

    best_id, best = None, 0
    for cand in body.get("candidates", []):
        for sample in cand.get("samples", []):
            feats = extract(sample)
            if feats is None:
                continue
            n = inliers(probe, feats)
            if n > best:
                best_id, best = cand.get("id"), n

    log.info("identify: best_inliers=%s (need %s)", best, MIN_INLIERS)
    if best_id is None or best < MIN_INLIERS:
        return jsonify(matched=False, best_inliers=best)

    return jsonify(matched=True, id=best_id, score=round(min(100.0, best * 100.0 / FULL_SCORE_INLIERS), 1))


if __name__ == "__main__":
    app.run(host="127.0.0.1", port=int(os.environ.get("PORT", "5000")))