#!/bin/zsh

# WooEvents build script
# Usage: ./build.sh
# Creates a distributable zip at the parent directory level

PLUGIN_DIR="$(cd "$(dirname "$0")" && pwd)"
PLUGIN_NAME="WooEvents"
PARENT_DIR="$(dirname "$PLUGIN_DIR")"

# Extract version from wooevents.php
VERSION=$(grep "Version:" "$PLUGIN_DIR/wooevents.php" | head -1 | sed "s/.*Version:[[:space:]]*//" | tr -d '[:space:]')

ZIP_NAME="${PLUGIN_NAME}-${VERSION}.zip"
ZIP_PATH="${PARENT_DIR}/${ZIP_NAME}"

echo "Building ${ZIP_NAME}..."

# Remove existing zip if present
[ -f "$ZIP_PATH" ] && rm "$ZIP_PATH"

cd "$PARENT_DIR" && zip -r "$ZIP_NAME" "$PLUGIN_NAME" \
  --exclude "${PLUGIN_NAME}/tests/*" \
  --exclude "${PLUGIN_NAME}/.git/*" \
  --exclude "${PLUGIN_NAME}/.DS_Store" \
  --exclude "${PLUGIN_NAME}/build.sh"

echo "Done: $(du -sh "$ZIP_PATH" | cut -f1) → $ZIP_PATH"
