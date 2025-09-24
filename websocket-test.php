<?php
session_start();
if (empty($_SESSION['ws_token'])) {
    $_SESSION['ws_token'] = bin2hex(random_bytes(32));
}
?>
<!DOCTYPE html>
<html>
<head>
    <title>WebSocket Connection Test</title>
    <style>
        .container { display: flex; }
        .panel { flex: 1; margin: 10px; padding: 20px; border: 1px solid #ccc; }
        .status { padding: 10px; margin: 10px 0; }
        .connected { background-color: #dff0d8; }
        .disconnected { background-color: #f2dede; }
        .message { padding: 5px; margin: 5px 0; border-bottom: 1px solid #eee; }
    </style>
</head>
<body>
    <div class="container">
        <div class="panel">
            <h2>Customer Side</h2>
            <div id="customerStatus" class="status disconnected">Disconnected</div>
            <div id="customerMessages"></div>
            <button onclick="sendTestOrder()">Send Test Order</button>
        </div>
        <div class="panel">
            <h2>Crew Side</h2>
            <div id="crewStatus" class="status disconnected">Disconnected</div>
            <div id="crewMessages"></div>
        </div>
    </div>

    <script>
        // WebSocket Configuration
        const WS_CONFIG = {
            host: '127.0.0.1',
            port: 8080,
            path: '/ws',
            maxReconnectAttempts: 5,
            reconnectInterval: 2000
        };

        // Auth token from PHP session
        const WS_AUTH_TOKEN = '<?php echo $_SESSION['ws_token']; ?>';

        function log(side, message) {
            const container = document.getElementById(side + 'Messages');
            const div = document.createElement('div');
            div.className = 'message';
            div.textContent = `${new Date().toLocaleTimeString()}: ${message}`;
            container.insertBefore(div, container.firstChild);
        }

        function updateStatus(side, connected) {
            const status = document.getElementById(side + 'Status');
            status.textContent = connected ? 'Connected' : 'Disconnected';
            status.className = 'status ' + (connected ? 'connected' : 'disconnected');
        }

        function createWebSocket(side) {
            const ws = new WebSocket(`ws://${WS_CONFIG.host}:${WS_CONFIG.port}`);

            ws.onopen = () => {
                updateStatus(side, true);
                log(side, 'WebSocket connected');
                
                // Send authentication message
                ws.send(JSON.stringify({
                    type: 'authenticate',
                    token: WS_AUTH_TOKEN,
                    role: side
                }));
            };

            ws.onmessage = (event) => {
                const data = JSON.parse(event.data);
                log(side, `Received: ${JSON.stringify(data)}`);
            };

            ws.onerror = (error) => {
                log(side, 'WebSocket error occurred');
                console.error(`${side} WebSocket error:`, error);
            };

            ws.onclose = () => {
                updateStatus(side, false);
                log(side, 'WebSocket disconnected');
                // Attempt to reconnect after 2 seconds
                setTimeout(() => createWebSocket(side), 2000);
            };

            return ws;
        }

        function sendTestOrder() {
            if (customerWs && customerWs.readyState === WebSocket.OPEN) {
                const testOrder = {
                    type: 'new_order',
                    order: {
                        id: Date.now(),
                        items: [
                            { name: 'Test Item 1', quantity: 2, price: 100 },
                            { name: 'Test Item 2', quantity: 1, price: 150 }
                        ],
                        total: 350,
                        customer: {
                            name: 'Test Customer',
                            phone: '1234567890'
                        }
                    }
                };
                customerWs.send(JSON.stringify(testOrder));
                log('customer', 'Sent test order');
            } else {
                log('customer', 'Cannot send order - WebSocket not connected');
            }
        }

        // Create WebSocket connections
        let customerWs = createWebSocket('customer');
        let crewWs = createWebSocket('crew');
    </script>
</body>
</html>