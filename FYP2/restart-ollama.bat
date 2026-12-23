@echo off
setlocal
title Restart Ollama

set "OLLAMA_DIR=%LOCALAPPDATA%\Programs\Ollama"
set "OLLAMA_APP=%OLLAMA_DIR%\ollama app.exe"
set "OLLAMA_CLI=%OLLAMA_DIR%\ollama.exe"
set "OLLAMA_HOST=127.0.0.1:12000"

echo Closing stuck Ollama processes...
taskkill /F /IM "ollama runner.exe" >nul 2>&1
taskkill /F /IM "ollama.exe" >nul 2>&1
taskkill /F /IM "ollama app.exe" >nul 2>&1
timeout /t 2 /nobreak >nul

if exist "%OLLAMA_APP%" (
    echo Starting Ollama app...
    start "" "%OLLAMA_APP%"
) else if exist "%OLLAMA_CLI%" (
    echo Ollama app was not found. Starting the local server directly...
    start "Ollama server" /min "%OLLAMA_CLI%" serve
) else (
    where ollama.exe >nul 2>&1
    if errorlevel 1 (
        echo ERROR: Could not find Ollama. Expected it under:
        echo %OLLAMA_DIR%
        pause
        exit /b 1
    )
    echo Starting the local Ollama server from PATH...
    start "Ollama server" /min ollama.exe serve
)

echo Waiting for the Ollama API at http://127.0.0.1:12000 ...
call :wait_for_api 20
if errorlevel 1 (
    if exist "%OLLAMA_CLI%" (
        echo The app did not start its API. Starting ollama serve directly...
        start "Ollama server" /min "%OLLAMA_CLI%" serve
    ) else (
        echo The Ollama API is still unavailable.
        pause
        exit /b 1
    )
    call :wait_for_api 30
)

if errorlevel 1 (
    echo ERROR: Ollama did not become ready. Check the Ollama app or server window.
    pause
    exit /b 1
)

echo Ollama API is ready. You can retry the chat now.
pause
exit /b 0

:wait_for_api
powershell -NoProfile -ExecutionPolicy Bypass -Command "$deadline=(Get-Date).AddSeconds(%~1); while ((Get-Date) -lt $deadline) { try { $null=Invoke-RestMethod -Uri 'http://127.0.0.1:12000/api/tags' -TimeoutSec 2; exit 0 } catch {}; Start-Sleep -Seconds 2 }; exit 1"
exit /b %errorlevel%
