import asyncio
import json
import os
import sys
import edge_tts


async def synthesize_item(
    sem: asyncio.Semaphore,
    voice: str,
    rate: str,
    item: dict,
) -> None:
    idx = item["index"]
    text = str(item.get("text", "")).strip()
    output = item["output"]

    if not text:
        print(json.dumps({"index": idx, "ok": False}), flush=True)
        return

    parent = os.path.dirname(output)
    if parent:
        os.makedirs(parent, exist_ok=True)

    if os.path.isfile(output) and os.path.getsize(output) > 0:
        print(json.dumps({"index": idx, "ok": True, "skipped": True}), flush=True)
        return

    async with sem:
        ok = False
        for attempt in range(1, 4):
            try:
                communicate = edge_tts.Communicate(text, voice, rate=rate)
                await communicate.save(output)
                if os.path.isfile(output) and os.path.getsize(output) > 0:
                    ok = True
                    break
            except Exception as exc:
                sys.stderr.write(f"[index={idx} attempt={attempt}] {exc}\n")
                sys.stderr.flush()

            try:
                if os.path.exists(output):
                    os.remove(output)
            except OSError:
                pass

            if attempt < 3:
                await asyncio.sleep(attempt)

        if not ok:
            try:
                if os.path.exists(output):
                    os.remove(output)
            except OSError:
                pass

        print(json.dumps({"index": idx, "ok": ok}), flush=True)


async def main() -> int:
    if hasattr(sys.stdout, "reconfigure"):
        sys.stdout.reconfigure(encoding="utf-8")
    if hasattr(sys.stderr, "reconfigure"):
        sys.stderr.reconfigure(encoding="utf-8")

    if len(sys.argv) < 2:
        sys.stderr.write("Usage: edge_tts_batch.py <manifest.json>\n")
        return 1

    manifest_path = sys.argv[1]
    with open(manifest_path, "r", encoding="utf-8") as f:
        manifest = json.load(f)

    voice = manifest.get("voice", "id-ID-GadisNeural")
    rate = manifest.get("rate", "+0%")
    concurrency = max(1, int(manifest.get("concurrency", 6)))
    items = manifest.get("items", [])

    sem = asyncio.Semaphore(concurrency)
    tasks = [synthesize_item(sem, voice, rate, item) for item in items]
    await asyncio.gather(*tasks)
    return 0


if __name__ == "__main__":
    raise SystemExit(asyncio.run(main()))
