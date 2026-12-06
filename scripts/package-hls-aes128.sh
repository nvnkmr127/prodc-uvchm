#!/usr/bin/env bash
set -euo pipefail

# Package a video/audio file into AES-128 encrypted HLS (.m3u8 + .ts) for R2 upload.
# Usage: ./scripts/package-hls-aes128.sh <input_file> <output_dir> <key_url>
# Example: ./scripts/package-hls-aes128.sh lecture.mp4 ./out/lesson-12 https://portal.uvchm.com/api/v1/lessons/12/key

if [ "$#" -lt 3 ]; then
  echo "Usage: $0 <input_file> <output_dir> <key_url>" >&2
  exit 1
fi

INPUT_FILE="$1"
OUTPUT_DIR="$2"
KEY_URL="$3"

mkdir -p "$OUTPUT_DIR"

KEY_FILE="$OUTPUT_DIR/enc.key"
KEY_INFO_FILE="$OUTPUT_DIR/enc.keyinfo"

openssl rand 16 > "$KEY_FILE"
KEY_HEX=$(xxd -p -c 32 "$KEY_FILE")
IV_HEX=$(openssl rand -hex 16)

printf "%s\n%s\n%s\n" "$KEY_URL" "$KEY_FILE" "$IV_HEX" > "$KEY_INFO_FILE"

ffmpeg -y -i "$INPUT_FILE" \
  -c:v libx264 -preset fast -crf 22 -c:a aac -b:a 128k \
  -hls_time 6 \
  -hls_playlist_type vod \
  -hls_key_info_file "$KEY_INFO_FILE" \
  -hls_segment_filename "$OUTPUT_DIR/seg_%04d.ts" \
  "$OUTPUT_DIR/master.m3u8"

rm -f "$KEY_INFO_FILE"
echo "Packaged HLS to $OUTPUT_DIR"
echo "Store this hex key on learning_lessons.encryption_key (do NOT upload enc.key to R2): $KEY_HEX"
