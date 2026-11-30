@echo off
REM Build satu binary: UI (Vue) di-embed ke program Go. Hasil: kosku.exe
setlocal
cd /d "%~dp0"

REM Pastikan path Go & Node terbaca
set "PATH=%PATH%;C:\Program Files\Go\bin;C:\Program Files\nodejs"

echo [1/2] Build UI frontend (hasil ke folder backend/dist)...
cd frontend
call npm install || exit /b 1
call npm run build || exit /b 1
cd ..

echo [2/2] Build program Go (folder backend/dist ikut di-embed)...
cd backend
go build -trimpath -ldflags="-s -w" -o ..\kosku.exe . || exit /b 1
cd ..

echo ========================================================
echo Selesai: kosku.exe berhasil dibuat di root folder!
echo Jalankan dari folder yang berisi file .env, lalu buka http://localhost:8080
echo ========================================================
pause
