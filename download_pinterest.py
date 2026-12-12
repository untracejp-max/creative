#!/usr/bin/env python3
"""Pinterest の画像・動画をローカルへ保存するスクリプト。

対応URL:
  * ピン単体      https://www.pinterest.com/pin/1234567890/
  * ボード        https://www.pinterest.com/<user>/<board>/
  * セクション    https://www.pinterest.com/<user>/<board>/<section>/
  * 短縮URL       https://pin.it/xxxxxx

保存先: ./downloads/<ボード名 or ピンID>/   (既存ファイルはスキップ)

初回のみ `--login` でヘッドフルブラウザを開き、手動ログインしてください。
セッションは ./user_data に保存され、次回以降は自動で再利用されます。
個人利用の範囲で、Pinterest の利用規約・著作権を守ってご利用ください。
"""

from __future__ import annotations

import argparse
import json
import random
import re
import shutil
import subprocess
import sys
import time
from dataclasses import dataclass
from pathlib import Path
from urllib.parse import unquote, urlparse

import requests

# --------------------------------------------------------------------------
# 定数
# --------------------------------------------------------------------------
USER_AGENT = (
    "Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 "
    "(KHTML, like Gecko) Chrome/124.0.0.0 Safari/537.36"
)
REFERER = "https://www.pinterest.com/"
ALLOWED_HOST_RE = re.compile(r"(^|\.)(pinterest\.[a-z.]+|pin\.it)$", re.I)

# i.pinimg.com/<236x|474x|564x|736x|originals>/aa/bb/cc/<hash>.<ext>
# アバター等の "75x75_RS" は \d+x のみ許可しているので除外される。
PIN_IMAGE_RE = re.compile(
    r"^https://i\.pinimg\.com/(?:\d+x|originals)/"
    r"(?P<tail>[0-9a-f]{2}/[0-9a-f]{2}/[0-9a-f]{2}/[^/?#]+)$",
    re.I,
)
PIN_ID_RE = re.compile(r"/pin/(?:[^/]*?-)?(\d+)")
MEDIA_URL_RE = re.compile(r"\.(?:mp4|m3u8)(?:\?|$)", re.I)
MP4_RE = re.compile(r"\.mp4(\?|$)", re.I)
M3U8_RE = re.compile(r"\.m3u8(\?|$)", re.I)
QUALITY_RE = re.compile(r"(\d{3,4})[wp]", re.I)

PAGE_TIMEOUT_MS = 60_000
DOWNLOAD_TIMEOUT_S = 30
MAX_RETRIES = 2
RETRY_STATUSES = (429, 500, 502, 503, 504)
BOARD_SCOPE_SELECTOR = '[data-test-id="board-feed"]'

# グリッド内のピンを収集する (仮想スクロールで消えるため毎回呼ぶ)
GRID_JS = r"""
(scopeSel) => {
  const root = (scopeSel && document.querySelector(scopeSel)) || document;
  const out = [];
  root.querySelectorAll('a[href*="/pin/"]').forEach(a => {
    const m = (a.getAttribute('href') || '').match(/\/pin\/(?:[^/]*?-)?(\d+)/);
    if (!m) return;
    const img = a.querySelector('img');
    const tile = a.closest('[data-test-id="pin"], [data-grid-item="true"]') || a;
    const isVideo = !!(
      tile.querySelector('video, [data-test-id*="video" i], [data-test-id="PinTypeIdentifier"]') ||
      (img && /videos\/thumbnails/.test(img.src))
    );
    out.push({
      id: m[1],
      src: img ? (img.currentSrc || img.src || '') : '',
      srcset: img ? (img.srcset || '') : '',
      video: isVideo,
    });
  });
  return out;
}
"""


# --------------------------------------------------------------------------
# 純粋関数 (ネットワーク不要 / テスト対象)
# --------------------------------------------------------------------------
@dataclass(frozen=True)
class PinMedia:
    """ピンページから取得したメディア情報。"""

    image_url: str | None = None
    mp4_url: str | None = None
    hls_url: str | None = None
    video_hint: bool = False


@dataclass(frozen=True)
class GridPin:
    """ボードのグリッドから集めたピン1件。"""

    pin_id: str
    image_url: str | None
    is_video: bool


def normalize_url(raw: str) -> str:
    """スキームを補い、Pinterest 以外のホストを拒否する。"""
    url = raw.strip()
    if not re.match(r"^https?://", url, re.I):
        url = "https://" + url
    host = urlparse(url).hostname or ""
    if not ALLOWED_HOST_RE.search(host):
        raise ValueError(f"Pinterest のURLではありません: {raw}")
    return url


def extract_pin_id(url_or_path: str) -> str | None:
    match = PIN_ID_RE.search(urlparse(url_or_path).path or url_or_path)
    return match.group(1) if match else None


def sanitize_name(name: str, limit: int = 100) -> str:
    """ファイル/フォルダ名として安全な文字列にする (パストラバーサル対策込み)。"""
    cleaned = re.sub(r'[\\/:*?"<>|\s\x00-\x1f]+', "_", name).strip("._")
    return cleaned[:limit] or "pinterest"


def folder_name_for(url: str) -> str:
    """ピンならピンID、ボード/セクションならボード名(+セクション名)。"""
    pin_id = extract_pin_id(url)
    if pin_id:
        return pin_id
    parts = [unquote(p) for p in urlparse(url).path.split("/") if p]
    if len(parts) >= 2:
        return sanitize_name("_".join(parts[1:]))
    return sanitize_name(parts[0] if parts else "pinterest")


def image_candidates(url: str) -> list[str]:
    """サムネイルURL → [originals, 736x] の順の高画質候補。ピン画像以外は []。"""
    match = PIN_IMAGE_RE.match(url or "")
    if not match:
        return []
    tail = match.group("tail")
    return [
        f"https://i.pinimg.com/originals/{tail}",
        f"https://i.pinimg.com/736x/{tail}",
    ]


def first_pin_image(src: str, srcset: str) -> str | None:
    """src → srcset の順で、ピン画像として有効な最初のURLを返す。"""
    urls = [src] + [entry.split()[0] for entry in srcset.split(",") if entry.strip()]
    return next((u for u in urls if PIN_IMAGE_RE.match(u or "")), None)


def _walk(node):
    """JSONを深さ優先で辿り、全ての dict を yield する。"""
    stack = [node]
    while stack:
        cur = stack.pop()
        if isinstance(cur, dict):
            yield cur
            stack.extend(cur.values())
        elif isinstance(cur, list):
            stack.extend(cur)


def _quality(entry: dict) -> int:
    return int(entry.get("width") or 0) * int(entry.get("height") or 0)


def media_from_pin_json(blobs: list, pin_id: str) -> PinMedia:
    """ページ埋め込みJSONから、指定ピン自身のメディアだけを取り出す。

    関連ピン(おすすめ)の動画を誤って拾わないよう、id が一致するノードに限定する。
    """
    nodes = [
        d
        for blob in blobs
        for d in _walk(blob)
        if str(d.get("id")) == pin_id
        and ("images" in d or "videos" in d or "story_pin_data" in d)
    ]
    if not nodes:
        return PinMedia()

    mp4s: list[dict] = []
    hls: list[dict] = []
    image_url = None
    hint = False
    for node in nodes:
        orig = (node.get("images") or {}).get("orig") or {}
        image_url = image_url or orig.get("url")
        hint = hint or bool(node.get("videos") or node.get("story_pin_data"))
        for d in _walk(node):
            for entry in (d.get("video_list") or {}).values():
                url = (entry or {}).get("url") or ""
                if MP4_RE.search(url):
                    mp4s.append(entry)
                elif M3U8_RE.search(url):
                    hls.append(entry)
    best_mp4 = max(mp4s, key=_quality)["url"] if mp4s else None
    best_hls = max(hls, key=_quality)["url"] if hls else None
    return PinMedia(image_url, best_mp4, best_hls, hint or bool(mp4s or hls))


def media_from_network(urls: list[str]) -> PinMedia:
    """ネットワーク監視で拾った .mp4/.m3u8 URL から最高画質を選ぶ (JSON取得失敗時の保険)。"""

    def score(u: str) -> int:
        m = QUALITY_RE.search(u)
        return int(m.group(1)) if m else 0

    mp4s = sorted((u for u in urls if MP4_RE.search(u)), key=score)
    hls = [u for u in urls if M3U8_RE.search(u)]
    return PinMedia(None, mp4s[-1] if mp4s else None, hls[0] if hls else None, bool(mp4s or hls))


# --------------------------------------------------------------------------
# ダウンローダ
# --------------------------------------------------------------------------
class Downloader:
    def __init__(self, page, args, out_root: Path, captured: list[str]):
        self.page = page
        self.args = args
        self.out_root = out_root
        self.captured = captured
        self.stats = {"saved": 0, "skipped": 0, "failed": 0}
        self.session = requests.Session()
        self.session.headers.update({"User-Agent": USER_AGENT, "Referer": REFERER})

    # ---- 共通ユーティリティ -------------------------------------------
    def wait(self) -> None:
        """ブロック対策: リクエスト間に 1〜2 秒のランダム待機。"""
        time.sleep(random.uniform(self.args.min_delay, self.args.max_delay))

    @staticmethod
    def exists(out_dir: Path, stem: str) -> bool:
        return out_dir.exists() and any(
            p.stem == stem and p.suffix != ".part" for p in out_dir.iterdir()
        )

    def fetch(self, url: str, dest: Path, content_prefix: str) -> bool:
        """URLを dest に保存。失敗時は False。429/5xx は待って再試行。"""
        for attempt in range(MAX_RETRIES + 1):
            self.wait()
            try:
                with self.session.get(url, stream=True, timeout=DOWNLOAD_TIMEOUT_S) as resp:
                    if resp.status_code in RETRY_STATUSES and attempt < MAX_RETRIES:
                        time.sleep(5 * (attempt + 1))
                        continue
                    ctype = resp.headers.get("content-type", "")
                    if resp.status_code != 200 or not ctype.startswith(content_prefix):
                        return False
                    tmp = dest.with_suffix(dest.suffix + ".part")
                    with open(tmp, "wb") as fh:
                        for chunk in resp.iter_content(chunk_size=1 << 16):
                            fh.write(chunk)
                    tmp.replace(dest)
                    return True
            except requests.RequestException as exc:
                print(f"    ! 通信エラー: {exc}")
        return False

    # ---- 画像 ----------------------------------------------------------
    def save_image(self, thumb_url: str, out_dir: Path, stem: str) -> bool:
        if self.exists(out_dir, stem):
            self.stats["skipped"] += 1
            return True
        for url in image_candidates(thumb_url):
            ext = Path(urlparse(url).path).suffix or ".jpg"
            if self.fetch(url, out_dir / f"{stem}{ext}", "image/"):
                label = "originals" if "/originals/" in url else "736x"
                print(f"  [画像:{label}] {stem}{ext}")
                self.stats["saved"] += 1
                return True
        print(f"  [失敗] 画像 {stem}")
        self.stats["failed"] += 1
        return False

    # ---- 動画 ----------------------------------------------------------
    def save_video(self, media: PinMedia, pin_id: str, out_dir: Path) -> bool:
        if media.mp4_url and self.fetch(media.mp4_url, out_dir / f"{pin_id}.mp4", "video/"):
            print(f"  [動画:mp4] {pin_id}.mp4")
            return True
        target = media.hls_url or f"https://www.pinterest.com/pin/{pin_id}/"
        return self.run_ytdlp(target, out_dir, pin_id)

    def run_ytdlp(self, url: str, out_dir: Path, stem: str) -> bool:
        if not shutil.which("ffmpeg"):
            print("  ! ffmpeg が見つかりません。HLS(m3u8)の結合には ffmpeg が必要です。")
        self.wait()
        cmd = [
            sys.executable, "-m", "yt_dlp", "--no-playlist", "--quiet", "--no-warnings",
            "-f", "bv*+ba/b", "--merge-output-format", "mp4", "--remux-video", "mp4",
            "--referer", REFERER, "-o", str(out_dir / f"{stem}.%(ext)s"), url,
        ]
        try:
            result = subprocess.run(cmd, capture_output=True, text=True, timeout=600)
        except (OSError, subprocess.TimeoutExpired) as exc:
            print(f"  ! yt-dlp 実行失敗: {exc}")
            return False
        if result.returncode != 0:
            tail = (result.stderr.strip().splitlines() or [""])[-1]
            print(f"  ! yt-dlp 失敗: {tail}")
            return False
        print(f"  [動画:yt-dlp] {stem}.mp4")
        return True

    # ---- ピンページ ----------------------------------------------------
    def read_pin_media(self, pin_id: str) -> PinMedia:
        """表示中のページから埋め込みJSON→ネットワーク監視の順でメディアを特定。"""
        raw = self.page.eval_on_selector_all(
            'script[type="application/json"]', "els => els.map(e => e.textContent)"
        )
        blobs = []
        for text in raw:
            try:
                blobs.append(json.loads(text))
            except (ValueError, TypeError):
                continue
        media = media_from_pin_json(blobs, pin_id)
        if media.image_url or media.mp4_url or media.hls_url or media.video_hint:
            return media
        # 通信監視は <video> がある時だけ信用する (おすすめ動画の誤取得を避ける)
        has_video_el = self.page.query_selector("video") is not None
        fallback = media_from_network(list(self.captured)) if has_video_el else PinMedia()
        og = None
        if self.page.query_selector('meta[property="og:image"]'):
            og = self.page.eval_on_selector('meta[property="og:image"]', "e => e.content")
        return PinMedia(og, fallback.mp4_url, fallback.hls_url, fallback.video_hint)

    def goto(self, url: str) -> None:
        self.captured.clear()
        self.wait()
        self.page.goto(url, wait_until="domcontentloaded", timeout=PAGE_TIMEOUT_MS)
        try:
            self.page.wait_for_load_state("networkidle", timeout=10_000)
        except Exception:  # noqa: BLE001 - networkidle に達しなくても続行する
            pass
        self.page.wait_for_timeout(1500)

    def process_pin_page(
        self, pin_id: str, out_dir: Path, fallback_thumb: str | None = None
    ) -> None:
        """ピンページ(既に開いている想定)から動画 or 最高画質画像を保存。"""
        if self.exists(out_dir, pin_id):
            print(f"  [skip] {pin_id}")
            self.stats["skipped"] += 1
            return
        media = self.read_pin_media(pin_id)
        if not self.args.no_video and media.video_hint:
            if self.save_video(media, pin_id, out_dir):
                self.stats["saved"] += 1
                return
            print(f"  ! 動画取得に失敗、画像にフォールバック: {pin_id}")
        thumb = media.image_url or fallback_thumb
        if thumb:
            self.save_image(thumb, out_dir, pin_id)
        else:
            print(f"  [失敗] 画像URLが見つかりません: {pin_id}")
            self.stats["failed"] += 1

    # ---- ボード --------------------------------------------------------
    def collect_board(self) -> list[GridPin]:
        seen: dict[str, GridPin] = {}
        idle = 0
        limit = self.args.max_pins
        self.page.mouse.move(600, 500)
        for i in range(1, self.args.max_scrolls + 1):
            has_scope = self.page.query_selector(BOARD_SCOPE_SELECTOR) is not None
            scope = BOARD_SCOPE_SELECTOR if has_scope else None
            added = 0
            for item in self.page.evaluate(GRID_JS, scope):
                thumb = first_pin_image(item["src"], item["srcset"])
                old = seen.get(item["id"])
                if old is None or (old.image_url is None and thumb):
                    is_video = item["video"] or bool(old and old.is_video)
                    seen[item["id"]] = GridPin(item["id"], thumb, is_video)
                    added += old is None
            idle = 0 if added else idle + 1
            print(f"  scroll {i}: 累計 {len(seen)} ピン (+{added})")
            if idle >= self.args.idle_limit or (limit and len(seen) >= limit):
                break
            self.page.mouse.wheel(0, 1400)
            self.wait()
        pins = list(seen.values())
        return pins[:limit] if limit else pins

    def process_board(self, out_dir: Path) -> None:
        pins = self.collect_board()
        print(f"== {len(pins)} ピンを処理します ==")
        for n, pin in enumerate(pins, 1):
            print(f"[{n}/{len(pins)}] pin {pin.pin_id}")
            if self.exists(out_dir, pin.pin_id):
                self.stats["skipped"] += 1
            elif pin.is_video and not self.args.no_video:
                self.goto(f"https://www.pinterest.com/pin/{pin.pin_id}/")
                self.process_pin_page(pin.pin_id, out_dir, pin.image_url)
            elif pin.image_url:
                self.save_image(pin.image_url, out_dir, pin.pin_id)
            else:
                print("  [失敗] 画像URLなし")
                self.stats["failed"] += 1

    # ---- エントリ ------------------------------------------------------
    def run(self, url: str, folder: str | None = None) -> None:
        self.goto(url)
        final_url = self.page.url
        out_dir = self.out_root / (sanitize_name(folder) if folder else folder_name_for(final_url))
        out_dir.mkdir(parents=True, exist_ok=True)
        print(f"URL   : {final_url}\n保存先: {out_dir}")
        pin_id = extract_pin_id(final_url)
        if pin_id:
            self.process_pin_page(pin_id, out_dir)
        else:
            self.process_board(out_dir)
        s = self.stats
        print(f"完了: 保存 {s['saved']} / スキップ {s['skipped']} / 失敗 {s['failed']}")


# --------------------------------------------------------------------------
# ログイン / CLI
# --------------------------------------------------------------------------
def is_logged_in(context) -> bool:
    return any(c["name"] == "_auth" and c["value"] == "1" for c in context.cookies())


def do_login(page, context) -> None:
    page.goto("https://www.pinterest.com/login/", timeout=PAGE_TIMEOUT_MS)
    print("ブラウザでPinterestにログインしてください (Google連携が弾かれる場合はメール+パスワードで)。")
    input("ログイン完了後、このターミナルで Enter を押してください > ")
    ok = is_logged_in(context)
    print("ログイン状態:", "OK (セッションを user_data に保存)" if ok else "未確認 (失敗の可能性)")


def parse_args(argv: list[str] | None = None) -> argparse.Namespace:
    p = argparse.ArgumentParser(description="Pinterest の画像・動画を保存する")
    p.add_argument("urls", nargs="*", help="ピン / ボード / セクション のURL (複数可)")
    p.add_argument("--list", dest="list_file", help="URLを1行1件で書いたテキストファイル (# 始まりは無視)")
    p.add_argument("--folder", help="全URLの保存先フォルダ名を統一する (例: moodboard)")
    p.add_argument("--login", action="store_true", help="ヘッドフルで開き手動ログイン(初回のみ)")
    p.add_argument("--headed", action="store_true", help="ブラウザを表示して実行 (デバッグ用)")
    p.add_argument("--out", default="./downloads", help="保存先ルート (default: ./downloads)")
    p.add_argument("--user-data", default="./user_data", help="セッション保存先 (default: ./user_data)")
    p.add_argument("--no-video", action="store_true", help="動画を保存しない")
    p.add_argument("--max-pins", type=int, default=0, help="ボードで処理する最大ピン数 (0=無制限)")
    p.add_argument("--max-scrolls", type=int, default=300, help="最大スクロール回数")
    p.add_argument("--idle-limit", type=int, default=5, help="新規ピンが増えないスクロールの連続上限")
    p.add_argument("--min-delay", type=float, default=1.0, help="リクエスト間の最小待機秒")
    p.add_argument("--max-delay", type=float, default=2.0, help="リクエスト間の最大待機秒")
    args = p.parse_args(argv)
    if not (args.urls or args.list_file or args.login):
        p.error("URL・--list・--login のいずれかを指定してください")
    if args.min_delay < 0 or args.max_delay < args.min_delay:
        p.error("--min-delay <= --max-delay (どちらも0以上) にしてください")
    return args


def collect_urls(urls: list[str], list_file: str | None) -> list[str]:
    """引数とリストファイルのURLを正規化し、重複を除いて順序を保つ。"""
    raw = list(urls)
    if list_file:
        lines = Path(list_file).read_text(encoding="utf-8").splitlines()
        raw += [ln.strip() for ln in lines if ln.strip() and not ln.strip().startswith("#")]
    return list(dict.fromkeys(normalize_url(u) for u in raw))


def _record_media_request(captured: list[str], url: str) -> None:
    if MEDIA_URL_RE.search(url) and "pinimg.com" in url:
        captured.append(url)


def main(argv: list[str] | None = None) -> int:
    args = parse_args(argv)
    try:
        urls = collect_urls(args.urls, args.list_file)
    except (ValueError, OSError) as exc:
        print(exc, file=sys.stderr)
        return 2

    from playwright.sync_api import sync_playwright  # 遅延import(純粋関数のテストで不要にするため)

    captured: list[str] = []
    with sync_playwright() as pw:
        context = pw.chromium.launch_persistent_context(
            str(Path(args.user_data).resolve()),
            headless=not (args.login or args.headed),
            user_agent=USER_AGENT,
            locale="ja-JP",
            viewport={"width": 1280, "height": 900},
            args=["--disable-blink-features=AutomationControlled"],
        )
        try:
            page = context.pages[0] if context.pages else context.new_page()
            page.on("request", lambda r: _record_media_request(captured, r.url))
            if args.login:
                do_login(page, context)
            if urls and not is_logged_in(context):
                print("! 未ログインです。ログイン壁で止まる場合は --login を実行してください。")
            downloader = Downloader(page, args, Path(args.out), captured)
            for n, url in enumerate(urls, 1):
                print(f"\n#### [{n}/{len(urls)}] {url}")
                try:
                    downloader.run(url, args.folder)
                except Exception as exc:  # noqa: BLE001 - 1件の失敗で全体を止めない
                    print(f"! 失敗: {exc}", file=sys.stderr)
                    downloader.stats["failed"] += 1
        except KeyboardInterrupt:
            print("\n中断しました (取得済みファイルは保持されています)")
            return 130
        finally:
            context.close()
    return 0


if __name__ == "__main__":
    sys.exit(main())
