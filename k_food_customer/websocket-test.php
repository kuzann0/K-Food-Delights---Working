<?php
// Set appropriate headers for testing
header('Content-Type: text/html');
?>
<!DOCTYPE html>
<html>
<head>
    <title>WebSocket Test</title>
</head>
<body>
    <h2>WebSocket Connection Test</h2>
    <div id="status">Status: Connecting...</div>
    <div id="messages"></div>

    <script>
        document.addEventListener('DOMContentLoaded', () => {
            const statusDiv = document.getElementById('status');
            const messagesDiv = document.getElementById('messages');

            function log(message) {
                const div = document.createElement('div');
                div.textContent = `${new Date().toLocaleTimeString()}: ${message}`;
                messagesDiv.appendChild(div);
            }

            try {
                // Create WebSocket connection
                const socket = new WebSocket('ws://127.0.0.1:8080');

                socket.onopen = () => {
                    statusDiv.textContent = 'Status: Connected';
                    log('WebSocket connection established');

                    // Send a test message
                    socket.send(JSON.stringify({
                        type: 'test',
                        message: 'Hello WebSocket Server!'
                    }));
                };

                socket.onmessage = (event) => {
                    log(`Received: ${event.data}`);
                };

                socket.onerror = (error) => {
                    statusDiv.textContent = 'Status: Error';
                    log('WebSocket error occurred');
                    console.error('WebSocket error:', error);
                };

                socket.onclose = () => {
                    statusDiv.textContent = 'Status: Disconnected';
                    log('WebSocket connection closed');
                };

            } catch (error) {
                statusDiv.textContent = 'Status: Failed to connect';
                log(`Error: ${error.message}`);
                console.error('WebSocket creation error:', error);
            }
        });
    </script>
</body>
</html>