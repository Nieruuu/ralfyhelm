@echo off
chcp 65001 >nul
echo 🚀 Rafly Helm - Fast Docker Setup (Windows)
echo.

REM Check if .env exists
if not exist ".env" (
    echo ⚠ .env not found, creating from .env.example...
    copy .env.example .env
    echo ✅ .env created
    echo ⚠ Please edit .env and set DB_HOST=localhost, DB_PORT=3307
    pause
)

echo 🐳 Starting MySQL and n8n only (fastest)...
docker-compose -f docker-compose.quick.yml up -d mysql n8n

echo ⏳ Waiting for MySQL (10 seconds)...
timeout /t 10 /nobreak >nul

echo ✅ Done!
echo.
echo 📱 Services:
echo   • MySQL: localhost:3307
echo   • n8n:   http://localhost:5678
echo.
echo 💡 Run Laravel with: php artisan serve --port=8080
echo    Or use Laragon/XAMPP
echo.
pause
