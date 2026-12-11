# GENERATED from survos/errand-contracts (lib/errand-contracts/bin/export) — DO NOT EDIT.
# Source of truth: the #[WireShape] DTOs. A changed shape gets a new version; regenerate instead of editing.
from __future__ import annotations

from enum import Enum
from typing import Literal, Union

from pydantic import BaseModel, ConfigDict, Field

SHAPE_VERSIONS: dict[str, int] = {
    "errand.asr.transcribe": 1,
    "errand.reply": 1,
}
SHAPE_FINGERPRINTS: dict[str, str] = {
    "errand.asr.transcribe": "67f0fab5aae3ef065a40e9c0ecafb4e944671d3df66a177478e5816a61e8fa94",
    "errand.reply": "a1da82e718d6fed461847f24602c50a8d722e47119c087e1b23aec5eafe50dd7",
}


class ErrandError(BaseModel):
    model_config = ConfigDict(extra='ignore')

    code: ErrorCode
    message: str
    retryable: bool = False


class ErrorCode(str, Enum):
    INPUT_UNREACHABLE = "input_unreachable"
    INPUT_UNREADABLE = "input_unreadable"
    TOO_LONG = "too_long"
    ENGINE_ERROR = "engine_error"
    GEOMETRY_MISMATCH = "geometry_mismatch"
    DEADLINE_PASSED = "deadline_passed"
    UNSUPPORTED = "unsupported"
    INTERNAL = "internal"


class Group(BaseModel):
    model_config = ConfigDict(extra='ignore')

    id: str
    index: int | None = None


class InputRef(BaseModel):
    model_config = ConfigDict(extra='ignore')

    url: str
    hash: str | None = None
    bytes: int | None = None
    mime: str | None = None


class OutputRef(BaseModel):
    model_config = ConfigDict(extra='ignore')

    url: str
    hash: str
    bytes: int
    mime: str
    encoding: str | None = None


class Priority(str, Enum):
    BULK = "bulk"
    NORMAL = "normal"
    HIGH = "high"


class Reply(BaseModel):
    model_config = ConfigDict(extra='ignore')

    type: Literal["errand.reply"]
    schema_version: Literal[1]
    key: str
    errand: str
    status: Status
    output: list[OutputRef] = Field(default_factory=list)
    receipt: str | None = None
    provenance: dict[str, str] = Field(default_factory=dict)
    metrics: dict[str, float] = Field(default_factory=dict)
    input_hash: str | None = None
    cached: bool = False
    ref: str | None = None
    group: Group | None = None
    reason: str | None = None
    error: ErrandError | None = None


class Status(str, Enum):
    SUCCEEDED = "succeeded"
    SKIPPED = "skipped"
    FAILED = "failed"


class TranscribeAudio(BaseModel):
    model_config = ConfigDict(extra='ignore')

    type: Literal["errand.asr.transcribe"]
    schema_version: Literal[1]
    key: str
    input: list[InputRef]
    params: TranscribeParams
    reply_to: str
    client: str
    ref: str | None = None
    group: Group | None = None
    priority: Priority = "bulk"
    force: bool = False
    not_after: str | None = None


class TranscribeParams(BaseModel):
    model_config = ConfigDict(extra='ignore')

    model: str = "whisper-1"
    language: str | None = None
    timestamp_granularities: list[str] = Field(default_factory=lambda: ["segment","word"])
    piece_seconds: int = 600
    overlap_seconds: int = 3
    stitcher: int = 1


ErrandMessage = Union[TranscribeAudio, Reply]
