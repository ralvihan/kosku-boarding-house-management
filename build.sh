#!/bin/sh
# Build satu binary: UI (Vue) di-embed ke program Go. Hasil: ./kosku
# Build untuk Linux dari Windows (Git Bash/WSL): GOOS=linux GOARCH=amd64 sh build.sh
set -e
cd "$(dirname "$0")"

echo "[1/2] Build UI (hasil ke folder backend/dist)..."
cd frontend
npm install
npm run build
cd ..

echo "[2/2] Build program Go (folder backend/dist ikut di-embed)..."
cd backend
go build -trimpath -ldflags="-s -w" -o ../kosku .
cd ..

echo "Selesai: ./kosku"
