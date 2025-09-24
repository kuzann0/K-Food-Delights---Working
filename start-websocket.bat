@echo off
ECHO Starting K-Food Delights WebSocket Server...

REM Kill any existing WebSocket server
taskkill /F /FI "IMAGENAME eq php.exe" /FI "WINDOWTITLE eq WebSocket*" 2>NUL

REM Start the main WebSocket server
START "WebSocket Server" /MIN php ..\includes\start-websocket.php

ECHO WebSocket server started successfully!
ECHO WebSocket server is running at ws://localhost:8080
ECHO Press any key to stop the server...
PAUSE >NUL

REM Kill the WebSocket server when exiting
taskkill /F /FI "IMAGENAME eq php.exe" /FI "WINDOWTITLE eq WebSocket*"