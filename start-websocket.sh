#!/bin/bash

echo "Starting K-Food Delights WebSocket Server..."

# Kill any existing WebSocket server
pkill -f "php.*start-websocket.php"

# Start the main WebSocket server
php ../includes/start-websocket.php > websocket.log 2>&1 &
SERVER_PID=$!

echo "WebSocket server started successfully!"
echo "WebSocket server is running at ws://localhost:8080"
echo "Press Ctrl+C to stop the server..."

# Handle shutdown gracefully
function cleanup {
    echo "Stopping WebSocket server..."
    kill $SERVER_PID
    exit 0
}

trap cleanup SIGINT SIGTERM

# Keep script running
while true; do
    sleep 1
done