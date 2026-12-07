"""Face detection, landmarks, head turn and face features (ADR 0063).

The engine is stateless and knows no one: it is given images and returns,
for each, what it sees. It never stores an image or a feature vector, and it
never decides whether two faces are the same person: the platform keeps the
templates and makes that decision (Modules/FaceVerification).

Models (both from the OpenCV model zoo, Apache-2.0 / MIT):
  YuNet  face_detection_yunet_2023mar.onnx    faces, a confidence and 5 landmarks
  SFace  face_recognition_sface_2021dec.onnx  a 128-number feature of an aligned face
"""

from __future__ import annotations

import hashlib
import os
import threading
from dataclasses import dataclass, field

import cv2
import numpy as np

MODEL_FILES = {
    "detector": ("yunet.onnx", "8f2383e4dd3cfbb4553ea8718107fc0423210dc964f9f4280604804ed2552fa4"),
    "recognizer": ("sface.onnx", "0ba9fbfa01b5270c96627c4ef784da859931e02f04419c829e83484087c34e79"),
}

ENGINE_VERSION = "1.0.0"
# Changes whenever a model changes: a template made by another model is never compared.
FEATURE_MODEL = "sface-2021dec"

# Larger images are scaled down before detection: a face at a kiosk fills the frame.
MAX_SIDE = 960
# A face smaller than this (pixels between the eyes) is too far for a reliable feature.
MIN_EYE_DISTANCE = 28.0
DETECTION_THRESHOLD = 0.80


class EngineError(Exception):
    """An input the engine refuses: the message is a stable code, not prose."""


@dataclass
class FaceReading:
    faces: int
    confidence: float | None = None
    box: list[float] | None = None
    yaw: float | None = None
    eye_distance: float | None = None
    sharpness: float | None = None
    brightness: float | None = None
    fingerprint: str = ""
    feature: list[float] | None = None
    problems: list[str] = field(default_factory=list)

    def as_dict(self) -> dict:
        return {
            "faces": self.faces,
            "confidence": self.confidence,
            "box": self.box,
            "yaw": self.yaw,
            "eye_distance": self.eye_distance,
            "sharpness": self.sharpness,
            "brightness": self.brightness,
            "fingerprint": self.fingerprint,
            "feature": self.feature,
            "problems": self.problems,
        }


def model_path(directory: str, name: str) -> str:
    return os.path.join(directory, MODEL_FILES[name][0])


def verify_models(directory: str) -> None:
    """Refuses to start on a missing or altered model file."""
    for name, (file_name, expected) in MODEL_FILES.items():
        path = os.path.join(directory, file_name)
        if not os.path.isfile(path):
            raise RuntimeError(f"model {name} missing at {path}")
        digest = hashlib.sha256()
        with open(path, "rb") as handle:
            for chunk in iter(lambda: handle.read(1 << 20), b""):
                digest.update(chunk)
        if digest.hexdigest() != expected:
            raise RuntimeError(f"model {name} at {path} does not match its published checksum")


def yaw_ratio(landmarks: np.ndarray) -> float:
    """How far the head is turned, from the 5 landmarks.

    The nose tip's horizontal offset from the midpoint of the eyes, divided by
    the distance between the eyes: about 0 when the face looks at the camera.
    Positive when the nose is toward the image's right, which is the person
    turning to THEIR OWN LEFT (the camera faces them). A mirrored preview on
    the kiosk shows that turn as a turn to the left of the screen.
    """
    right_eye, left_eye, nose = landmarks[0], landmarks[1], landmarks[2]
    eye_mid_x = (right_eye[0] + left_eye[0]) / 2.0
    eye_distance = float(np.hypot(left_eye[0] - right_eye[0], left_eye[1] - right_eye[1]))
    if eye_distance < 1e-6:
        return 0.0
    return float((nose[0] - eye_mid_x) / eye_distance)


class FaceEngine:
    """Loaded once per process. OpenCV's DNN objects are not thread-safe: one lock."""

    def __init__(self, model_dir: str) -> None:
        verify_models(model_dir)
        self._detector = cv2.FaceDetectorYN.create(model_path(model_dir, "detector"), "", (320, 320), DETECTION_THRESHOLD, 0.3, 5000)
        self._recognizer = cv2.FaceRecognizerSF.create(model_path(model_dir, "recognizer"), "")
        self._lock = threading.Lock()

    @staticmethod
    def decode(data: bytes) -> np.ndarray:
        if not data:
            raise EngineError("image_empty")
        buffer = np.frombuffer(data, dtype=np.uint8)
        image = cv2.imdecode(buffer, cv2.IMREAD_COLOR)
        if image is None or image.ndim != 3 or image.shape[0] < 64 or image.shape[1] < 64:
            raise EngineError("image_unreadable")
        height, width = image.shape[:2]
        scale = MAX_SIDE / max(height, width)
        if scale < 1.0:
            image = cv2.resize(image, (int(round(width * scale)), int(round(height * scale))), interpolation=cv2.INTER_AREA)
        return image

    def read(self, data: bytes) -> FaceReading:
        image = self.decode(data)
        # Identical bytes after decoding give the same fingerprint: one photo sent twice is visible.
        fingerprint = hashlib.sha256(cv2.resize(image, (32, 32), interpolation=cv2.INTER_AREA).tobytes()).hexdigest()[:32]
        height, width = image.shape[:2]

        with self._lock:
            self._detector.setInputSize((width, height))
            _, faces = self._detector.detect(image)
            faces = [] if faces is None else [row for row in faces if row[14] >= DETECTION_THRESHOLD]
            reading = FaceReading(faces=len(faces), fingerprint=fingerprint)
            if len(faces) != 1:
                reading.problems.append("no_face" if not faces else "several_faces")
                return reading

            face = faces[0]
            landmarks = face[4:14].reshape(5, 2)
            aligned = self._recognizer.alignCrop(image, face)
            feature = self._recognizer.feature(aligned).flatten().astype(np.float64)

        norm = float(np.linalg.norm(feature))
        if norm < 1e-9:
            reading.problems.append("no_feature")
            return reading

        gray = cv2.cvtColor(aligned, cv2.COLOR_BGR2GRAY)
        eye_distance = float(np.hypot(*(landmarks[1] - landmarks[0])))
        reading.confidence = round(float(face[14]), 4)
        reading.box = [round(float(v), 1) for v in face[0:4]]
        reading.yaw = round(yaw_ratio(landmarks), 4)
        reading.eye_distance = round(eye_distance, 1)
        reading.sharpness = round(float(cv2.Laplacian(gray, cv2.CV_64F).var()), 1)
        reading.brightness = round(float(gray.mean()), 1)
        reading.feature = [round(float(v), 7) for v in (feature / norm)]

        if eye_distance < MIN_EYE_DISTANCE:
            reading.problems.append("face_too_small")
        if reading.brightness < 40:
            reading.problems.append("too_dark")
        elif reading.brightness > 225:
            reading.problems.append("too_bright")
        if reading.sharpness < 20:
            reading.problems.append("blurred")
        return reading
