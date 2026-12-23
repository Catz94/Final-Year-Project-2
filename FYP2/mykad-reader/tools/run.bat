@echo off
setlocal
cd /d "%~dp0"
echo. | "%~dp0reader.exe" > "%~dp0output.txt"
for %%F in (jpn1 jpn2 jpn3 jpn4 jpn5 jpn6) do if exist "%%F" del /q "%%F"
exit /b %errorlevel%
