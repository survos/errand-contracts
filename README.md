# errand-contracts
Versioned wire contract for errands: bulk tasks that apps send to shared capability queues (tasks.asr, tasks.tts.*, tasks.ocr, ...) and the replies edge workers send back. Plain JSON, no PHP classes on the wire; JSON Schema and Pydantic models are generated from the DTOs.. Split from survos/mono (lib/errand-contracts)
