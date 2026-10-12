"""Quick self-test with synthetic fingerprint-like images (no real scanner needed)."""
import os
os.environ["ALLOW_NO_TOKEN"] = "1"  # local self-test only: the real service requires MATCHER_TOKEN

import base64, cv2, numpy as np
from app import app

def ridge(seed):
    rng = np.random.default_rng(seed)
    n = rng.normal(size=(300, 300)).astype(np.float32)
    n = cv2.GaussianBlur(n, (0, 0), 6)
    yy, xx = np.mgrid[0:300, 0:300]
    f = np.sin((xx * np.cos(seed) + yy * np.sin(seed)) / 3.0 + n * 40)
    return cv2.normalize(f, None, 0, 255, cv2.NORM_MINMAX).astype(np.uint8)

def enc(img):
    return base64.b64encode(cv2.imencode(".png", img)[1]).decode()

def variant(img):
    m = cv2.getRotationMatrix2D((150, 150), 7, 1.0); m[:, 2] += (6, -4)
    out = cv2.warpAffine(img, m, (300, 300), borderValue=128)
    noise = np.random.default_rng(1).normal(0, 8, out.shape)
    return np.clip(out + noise, 0, 255).astype(np.uint8)

a, b = ridge(1), ridge(2)
c = app.test_client()
cands = [{"id": 1, "samples": [enc(a)]}, {"id": 2, "samples": [enc(b)]}]

r = c.post("/identify", json={"probe": enc(variant(b)), "candidates": cands}).get_json()
print("same finger, rotated+noisy ->", r)
r2 = c.post("/identify", json={"probe": enc(ridge(3)), "candidates": cands}).get_json()
print("unknown finger            ->", r2)