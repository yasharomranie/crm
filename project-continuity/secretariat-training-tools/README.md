# Reproduce the Secretariat training recordings
Only synthetic CRM fixtures and actual browser footage are accepted; never capture production customer, employee, token or operational information.
The recorder lives on an isolated test-only GitHub branch; do not merge fixture-login or runner credentials into the module.

## Offline Persian voice
Powered by [tiny-ava (Mehdi Allahyari / OncillaAI)](https://huggingface.co/mehdi-hf/tiny-ava), CC BY 4.0, Mana model voice.
Persian pronunciation model: [persian-g2p-tiny](https://huggingface.co/mehdi-hf/persian-g2p-tiny), MIT.
The script adapts the public demo's phoneme mapping. No cloud model, paid API, credentials, or real organizational information are sent. The model weights are not embedded in this repository.

Use an isolated temporary media directory, Python 3, numpy, onnxruntime and FFmpeg. Place these verified model assets relative to narrate.py:
- tiny-ava/model.onnx: https://huggingface.co/mehdi-hf/tiny-ava/resolve/main/onnx/tiny-ava-v2.onnx
  SHA256 ee49d4f51882cd7acbcd28ce7ace570e47897018d03db410b6b883bcc818bed2
- tiny-ava/config.json: https://huggingface.co/mehdi-hf/tiny-ava/resolve/main/onnx/tiny-ava-v2.json
- tiny-ava/tiny-ava-main/demo/assets/g2p/g2p_encoder.onnx:
  https://raw.githubusercontent.com/mallahyari/tiny-ava/main/demo/assets/g2p/g2p_encoder.onnx
  SHA256 aa22db88525e657f1c1d44ba55ebb1e7e08d8693dcc6a5a22a5c053b518a600f
- tiny-ava/tiny-ava-main/demo/assets/g2p/g2p_decoder.onnx:
  https://raw.githubusercontent.com/mallahyari/tiny-ava/main/demo/assets/g2p/g2p_decoder.onnx
  SHA256 8d6635098a78d9c3c6af4fb0d01f7b6a5f3d4396fc10b0e61959b384c237a4bc

Reconstruct the synthetic browser video from the raw chunks and verify its recorded SHA before rendering.
Run: python render_lessons.py <capture-directory> <render-output-directory> [comma-separated-lesson-ids]
The script uses only a passed capture manifest, adds offline spoken Persian, checks duration and streams, generates WebVTT and review frames. Failed/unfinished captures are not counted as films.
Review visual frames, narration, captions and steps before placing the matching 01..26 MP4 and VTT files under resources/secretariat-training. The private routes require role permission and membership. A lesson without both verified files is explicitly displayed as not ready. 
