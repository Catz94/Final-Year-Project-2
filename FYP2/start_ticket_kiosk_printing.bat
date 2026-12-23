@echo off
setlocal

set "CHROME_PATH=%ProgramFiles%\Google\Chrome\Application\chrome.exe"
if not exist "%CHROME_PATH%" set "CHROME_PATH=%ProgramFiles(x86)%\Google\Chrome\Application\chrome.exe"
if not exist "%CHROME_PATH%" set "CHROME_PATH=%LOCALAPPDATA%\Google\Chrome\Application\chrome.exe"

if not exist "%CHROME_PATH%" (
    echo Google Chrome could not be found.
    pause
    exit /b 1
)

set "KIOSK_PROFILE=%LOCALAPPDATA%\SmartHospitalTicketKiosk"
start "" "%CHROME_PATH%" --user-data-dir="%KIOSK_PROFILE%" --no-first-run --kiosk-printing --new-window "http://localhost:8000/patient-ui"

endlocal
