"""download_pinterest.py の純粋関数のテスト (ネットワーク/ブラウザ不使用)。"""

import sys
from pathlib import Path

import pytest

sys.path.insert(0, str(Path(__file__).resolve().parent.parent))

import download_pinterest as dp  # noqa: E402

TAIL = "ab/cd/ef/0123456789abcdef.jpg"


class TestImageCandidates:
    @pytest.mark.parametrize("size", ["236x", "474x", "564x", "736x", "originals"])
    def test_converts_any_size_to_originals_then_736x(self, size):
        result = dp.image_candidates(f"https://i.pinimg.com/{size}/{TAIL}")
        assert result == [
            f"https://i.pinimg.com/originals/{TAIL}",
            f"https://i.pinimg.com/736x/{TAIL}",
        ]

    def test_rejects_avatar_images(self):
        assert dp.image_candidates(f"https://i.pinimg.com/75x75_RS/{TAIL}") == []

    def test_rejects_non_pinimg_and_empty(self):
        assert dp.image_candidates("https://example.com/236x/" + TAIL) == []
        assert dp.image_candidates("") == []

    def test_first_pin_image_falls_back_to_srcset(self):
        srcset = f"https://i.pinimg.com/474x/{TAIL} 1x, https://i.pinimg.com/736x/{TAIL} 2x"
        assert dp.first_pin_image("data:image/gif;base64,xx", srcset).endswith(TAIL)
        assert dp.first_pin_image("", "") is None


class TestUrlHandling:
    def test_extract_pin_id_variants(self):
        assert dp.extract_pin_id("https://www.pinterest.com/pin/123456/") == "123456"
        assert dp.extract_pin_id("https://jp.pinterest.com/pin/some-title-789/") == "789"
        assert dp.extract_pin_id("https://www.pinterest.com/user/board/") is None

    def test_folder_name_for_pin_board_and_section(self):
        assert dp.folder_name_for("https://www.pinterest.com/pin/123/") == "123"
        assert dp.folder_name_for("https://www.pinterest.com/user/my-board/") == "my-board"
        assert dp.folder_name_for("https://www.pinterest.com/user/board/sec/") == "board_sec"

    def test_folder_name_blocks_path_traversal(self):
        name = dp.folder_name_for("https://www.pinterest.com/u/..%2F..%2Fetc/")
        assert "/" not in name and not name.startswith(".")

    def test_normalize_url_rejects_other_hosts(self):
        assert dp.normalize_url("pinterest.com/pin/1/") == "https://pinterest.com/pin/1/"
        assert dp.normalize_url("https://pin.it/abc") == "https://pin.it/abc"
        with pytest.raises(ValueError):
            dp.normalize_url("https://evilpinterest.com.example.org/pin/1/")


class TestVideoSelection:
    def _blob(self, pin_id="111", related_id="222"):
        return {
            "resources": [
                {
                    "id": pin_id,
                    "images": {"orig": {"url": f"https://i.pinimg.com/originals/{TAIL}"}},
                    "videos": {
                        "video_list": {
                            "V_480P": {"url": "https://v1.pinimg.com/a_480w.mp4", "width": 480, "height": 854},
                            "V_720P": {"url": "https://v1.pinimg.com/a_720w.mp4", "width": 720, "height": 1280},
                            "V_HLSV4": {"url": "https://v1.pinimg.com/a.m3u8", "width": 720, "height": 1280},
                        }
                    },
                },
                {
                    "id": related_id,
                    "images": {},
                    "videos": {"video_list": {"V_1080P": {"url": "https://v1.pinimg.com/z.mp4", "width": 1080, "height": 1920}}},
                },
            ]
        }

    def test_picks_highest_resolution_mp4_of_target_pin_only(self):
        media = dp.media_from_pin_json([self._blob()], "111")
        assert media.mp4_url.endswith("a_720w.mp4")
        assert media.hls_url.endswith("a.m3u8")
        assert media.image_url.endswith(TAIL)
        assert media.video_hint is True

    def test_image_only_pin_has_no_video(self):
        blob = {"id": "5", "images": {"orig": {"url": f"https://i.pinimg.com/originals/{TAIL}"}}}
        media = dp.media_from_pin_json([blob], "5")
        assert media.mp4_url is None and media.video_hint is False

    def test_unknown_pin_returns_empty(self):
        assert dp.media_from_pin_json([self._blob()], "999") == dp.PinMedia()

    def test_network_fallback_prefers_highest_quality(self):
        media = dp.media_from_network(
            ["https://v1.pinimg.com/x_480w.mp4", "https://v1.pinimg.com/x_720w.mp4", "https://v1.pinimg.com/x.m3u8"]
        )
        assert media.mp4_url.endswith("720w.mp4") and media.hls_url.endswith(".m3u8")


class TestCollectUrls:
    def test_merges_args_and_list_file_skipping_comments_and_duplicates(self, tmp_path):
        listing = tmp_path / "urls.txt"
        listing.write_text(
            "# moodboard\n\nhttps://www.pinterest.com/pin/1/\npinterest.com/u/b/\n", encoding="utf-8"
        )
        result = dp.collect_urls(["https://www.pinterest.com/pin/1/"], str(listing))
        assert result == ["https://www.pinterest.com/pin/1/", "https://pinterest.com/u/b/"]

    def test_rejects_foreign_host_in_list_file(self, tmp_path):
        listing = tmp_path / "urls.txt"
        listing.write_text("https://example.com/x\n", encoding="utf-8")
        with pytest.raises(ValueError):
            dp.collect_urls([], str(listing))

    def test_missing_list_file_raises_oserror(self, tmp_path):
        with pytest.raises(OSError):
            dp.collect_urls([], str(tmp_path / "missing.txt"))


class TestDuplicateCheckAndCli:
    def test_exists_ignores_part_files(self, tmp_path):
        (tmp_path / "1.jpg").write_bytes(b"x")
        (tmp_path / "2.jpg.part").write_bytes(b"x")
        assert dp.Downloader.exists(tmp_path, "1") is True
        assert dp.Downloader.exists(tmp_path, "2") is False

    def test_exists_false_when_dir_missing(self, tmp_path):
        assert dp.Downloader.exists(tmp_path / "nope", "1") is False

    def test_cli_requires_url_or_login(self):
        with pytest.raises(SystemExit):
            dp.parse_args([])

    def test_cli_rejects_inverted_delay(self):
        with pytest.raises(SystemExit):
            dp.parse_args(["https://pin.it/a", "--min-delay", "3", "--max-delay", "1"])
