@echo off
title [+] webSocketLiveConn - kuz.local
echo Starting K-Food Delights WebSocket Server...

REM Kill any existing PHP processes (optional, comment out if not needed)
taskkill /F /IM php.exe /T >nul 2>&1

REM Change to the websocket directory
cd /d "%~dp0"

REM Start the WebSocket server
php start-server.php

REM If the server crashes, wait before exit
timeout /t 5
