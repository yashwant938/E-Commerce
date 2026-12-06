#!/usr/bin/env python3
"""
Reproducible Automated Demo Recording Script (Playwright + Local HTTP Server).

Records a 1440x900 walkthrough video (.webm -> optional .mp4 via ffmpeg) and PNG
keyframes across all 4 workspaces of the PropTech Systems Studio (`demo/index.html`)
or a live Docker Compose instance (`http://localhost:8080`).

Prerequisites:
    pip install playwright
    playwright install chromium
    # Optional for MP4 transcode: ffmpeg on PATH

Usage:
    python scripts/record_demo.py --out docs/assets/demo_walkthrough.webm
"""
import argparse
import functools
import http.server
from pathlib import Path
import shutil
import subprocess
import threading
import time

REPO = Path(__file__).resolve().parents[1]


def start_static_server(directory: Path):
    handler = functools.partial(http.server.SimpleHTTPRequestHandler, directory=str(directory))
    server = http.server.ThreadingHTTPServer(("127.0.0.1", 0), handler)
    port = server.server_address[1]
    thread = threading.Thread(target=server.serve_forever, daemon=True)
    thread.start()
    return server, f"http://127.0.0.1:{port}/index.html"


def record(out_video: Path, target_url: str = None):
    try:
        from playwright.sync_api import sync_playwright
    except ImportError as exc:
        raise SystemExit(
            "Playwright is not installed. Run: pip install playwright && playwright install chromium"
        ) from exc

    server = None
    if not target_url:
        server, target_url = start_static_server(REPO / "demo")

    out_video.parent.mkdir(parents=True, exist_ok=True)
    video_dir = out_video.parent / "_tmp_video"
    video_dir.mkdir(exist_ok=True)

    try:
        with sync_playwright() as p:
            browser = p.chromium.launch(headless=True)
            context = browser.new_context(
                viewport={"width": 1440, "height": 900},
                record_video_dir=str(video_dir),
                record_video_size={"width": 1440, "height": 900},
            )
            page = context.new_page()
            page.goto(target_url, wait_until="networkidle")
            page.wait_for_timeout(1200)

            # 1. Workspace 01: NL-to-SQL & SQLi Shield
            page.fill("#nl-query", "sale under 80L in North Quarter with solar and terrace")
            page.wait_for_timeout(1500)
            page.fill("#nl-query", 'sale "x%\' OR 1=1 --"')
            page.wait_for_timeout(1500)

            # 2. Workspace 02: 3D Floorplan & Solar Raycaster
            page.locator("#spatial-workspace").scroll_into_view_if_needed()
            page.wait_for_timeout(1500)

            # 3. Workspace 03: Hedonic Valuation & Monte Carlo
            page.locator("#quant-workspace").scroll_into_view_if_needed()
            page.wait_for_timeout(1500)

            # 4. Workspace 04: Escrow Race, Contract Tamper & Fraud Monitor
            page.locator("#security-workspace").scroll_into_view_if_needed()
            page.wait_for_timeout(800)
            page.click("#btn-escrow-race")
            page.wait_for_timeout(1200)
            page.click('[data-tamper="html-bypass"]')
            page.wait_for_timeout(1200)
            page.click('[data-fraud-preset="price-tamper"]')
            page.wait_for_timeout(1500)

            raw_video = Path(page.video.path())
            context.close()
            browser.close()

        shutil.move(str(raw_video), str(out_video))
        shutil.rmtree(video_dir, ignore_errors=True)
        print(f"Recorded demo video to {out_video}")

        if shutil.which("ffmpeg") and out_video.suffix == ".webm":
            mp4_path = out_video.with_suffix(".mp4")
            subprocess.run(
                ["ffmpeg", "-y", "-i", str(out_video), "-c:v", "libx264", "-pix_fmt", "yuv420p", str(mp4_path)],
                check=True,
            )
            print(f"Transcoded MP4 to {mp4_path}")
    finally:
        if server:
            server.shutdown()
            server.server_close()


if __name__ == "__main__":
    parser = argparse.ArgumentParser()
    parser.add_argument("--out", default="docs/assets/demo_walkthrough.webm")
    parser.add_argument("--url", default=None)
    args = parser.parse_args()
    record(Path(args.out), args.url)
