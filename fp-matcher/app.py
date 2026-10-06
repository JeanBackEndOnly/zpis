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
import os

import cv2
import numpy as np
from flask import Flask, jsonify, request

app = Flask(__name__)

TOKEN = os.environ.get("MATCHER_TOKEN", "").strip()
MIN_INLIERS = int(os.environ.get("MIN_INLIERS", "15"))
FULL_SCORE_INLIERS = 40  # this many inliers (or more) = score 100

_sift = cv2.SIFT_create(nfeatures=800)
_clahe = cv2.createCLAHE(clipLimit=3.0, tileGridSize=(8, 8))
_matcher = cv2.BFMatcher(cv2.NORM_L2)


def extract(b64_png):
    """base64 PNG -> (keypoints, descriptors) or None if the image is unusable."""
    try:
        raw = base64.b64decode(b64_png, validate=False)
        img = cv2.imdecode(np.frombuffer(raw, np.uint8), cv2.IMREAD_GRAYSCALE)
    except Exception:
        return None
    if img is None or min(img.shape) < 32:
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
    pairs = _matcher.knnMatch(d1, d2, k=2)
    good = [p[0] for p in pairs if len(p) == 2 and p[0].distance < 0.75 * p[1].distance]
    if len(good) < 8:
        return 0
    src = np.float32([kp1[m.queryIdx].pt for m in good])
    dst = np.float32([kp2[m.trainIdx].pt for m in good])
    matrix, mask = cv2.estimateAffinePartial2D(src, dst, method=cv2.RANSAC, ransacReprojThreshold=6.0)
    return int(mask.sum()) if mask is not None else 0


@app.get("/health")
def health():
    return jsonify(status="ok")


@app.post("/identify")
def identify():
    if TOKEN and request.headers.get("Authorization", "") != f"Bearer {TOKEN}":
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

    if best_id is None or best < MIN_INLIERS:
        return jsonify(matched=False, best_inliers=best)

    return jsonify(matched=True, id=best_id, score=round(min(100.0, best * 100.0 / FULL_SCORE_INLIERS), 1))


if __name__ == "__main__":
    app.run(host="127.0.0.1", port=int(os.environ.get("PORT", "5000")))
