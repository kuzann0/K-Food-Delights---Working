// WebSocket Client Manager
class WebSocketManager {
    private static instance = null;
    private config = null;
    private socket = null;
    private reconnectAttempts = 0;
    private reconnectTimer = null;
    private heartbeatTimer = null;
    private messageQueue = [];
    private eventHandlers = new Map();
    private connectionStatus = false;
    private statusIndicators = new Set();

    static getInstance() {
        if (!WebSocketManager.instance) {
            WebSocketManager.instance = new WebSocketManager();
        }
        return WebSocketManager.instance;
    }

    constructor() {
        this.loadConfig();
        window.addEventListener('beforeunload', () => this.cleanup());
    }

    async loadConfig() {
        try {
            const response = await fetch('/config/websocket-client.json');
            if (!response.ok) throw new Error('Failed to load WebSocket config');
            this.config = await response.json();
            this.initializeConnection();
        } catch (error) {
            console.error('Failed to load WebSocket configuration:', error);
            // Fallback config
            this.config = {
                server: {
                    protocol: location.protocol === 'https:' ? 'wss' : 'ws',
                    host: location.hostname,
                    port: 8080,
                    endpoint: '/ws'
                },
                client: {
                    reconnectAttempts: 3,
                    reconnectInterval: 5000,
                    heartbeatInterval: 30000
                }
            };
        }
    }

    initializeConnection() {
        if (this.socket) {
            this.cleanup();
        }

        const protocol = this.config.server.protocol;
        const host = this.config.server.host;
        const port = this.config.server.port;
        const endpoint = this.config.server.endpoint;
        
        // Get authentication token from storage
        const token = localStorage.getItem('auth_token');
        const role = localStorage.getItem('user_role');
        
        if (!token || !role) {
            console.error('Authentication data missing');
            return;
        }

        const url = `${protocol}://${host}:${port}${endpoint}?token=${token}&role=${role}`;
        
        try {
            this.socket = new WebSocket(url);
            this.setupSocketHandlers();
        } catch (error) {
            console.error('WebSocket connection failed:', error);
            this.handleConnectionError();
        }
    }

    setupSocketHandlers() {
        this.socket.onopen = () => {
            console.log('WebSocket connected');
            this.connectionStatus = true;
            this.reconnectAttempts = 0;
            this.startHeartbeat();
            this.flushMessageQueue();
            this.updateStatusIndicators(true);
            this.emit('connection_status', { status: 'connected' });
        };

        this.socket.onclose = () => {
            console.log('WebSocket disconnected');
            this.connectionStatus = false;
            this.updateStatusIndicators(false);
            this.cleanup();
            this.handleReconnect();
            this.emit('connection_status', { status: 'disconnected' });
        };

        this.socket.onerror = (error) => {
            console.error('WebSocket error:', error);
            this.emit('connection_status', { status: 'error', error });
        };

        this.socket.onmessage = (event) => {
            try {
                const data = JSON.parse(event.data);
                if (data.type === 'heartbeat') {
                    this.handleHeartbeat();
                    return;
                }
                this.emit(data.type, data);
            } catch (error) {
                console.error('Failed to process message:', error);
            }
        };
    }

    startHeartbeat() {
        if (this.heartbeatTimer) {
            clearInterval(this.heartbeatTimer);
        }
        this.heartbeatTimer = setInterval(() => {
            this.send({ type: 'heartbeat', timestamp: Date.now() });
        }, this.config.client.heartbeatInterval);
    }

    handleHeartbeat() {
        // Reset connection monitoring
        if (this.heartbeatTimer) {
            clearInterval(this.heartbeatTimer);
        }
        this.startHeartbeat();
    }

    handleReconnect() {
        if (this.reconnectTimer) {
            clearTimeout(this.reconnectTimer);
        }

        if (this.reconnectAttempts >= this.config.client.reconnectAttempts) {
            console.error('Max reconnection attempts reached');
            this.emit('connection_status', { status: 'failed' });
            return;
        }

        this.reconnectAttempts++;
        console.log(`Reconnecting... Attempt ${this.reconnectAttempts}`);
        
        this.reconnectTimer = setTimeout(() => {
            this.initializeConnection();
        }, this.config.client.reconnectInterval);
    }

    send(data) {
        if (!this.connectionStatus) {
            console.log('Connection down, queueing message');
            this.messageQueue.push(data);
            return;
        }

        try {
            this.socket.send(JSON.stringify(data));
        } catch (error) {
            console.error('Failed to send message:', error);
            this.messageQueue.push(data);
        }
    }

    flushMessageQueue() {
        while (this.messageQueue.length > 0) {
            const message = this.messageQueue.shift();
            this.send(message);
        }
    }

    on(event, handler) {
        if (!this.eventHandlers.has(event)) {
            this.eventHandlers.set(event, new Set());
        }
        this.eventHandlers.get(event).add(handler);
    }

    off(event, handler) {
        if (this.eventHandlers.has(event)) {
            this.eventHandlers.get(event).delete(handler);
        }
    }

    emit(event, data) {
        if (this.eventHandlers.has(event)) {
            this.eventHandlers.get(event).forEach(handler => {
                try {
                    handler(data);
                } catch (error) {
                    console.error(`Error in ${event} handler:`, error);
                }
            });
        }
    }

    addStatusIndicator(element) {
        this.statusIndicators.add(element);
        this.updateStatusIndicators(this.connectionStatus);
    }

    updateStatusIndicators(connected) {
        this.statusIndicators.forEach(indicator => {
            if (indicator instanceof HTMLElement) {
                indicator.className = `status-indicator ${connected ? 'connected' : 'disconnected'}`;
                indicator.textContent = connected ? 'Connected' : 'Disconnected';
            }
        });
    }

    cleanup() {
        if (this.heartbeatTimer) {
            clearInterval(this.heartbeatTimer);
        }
        if (this.reconnectTimer) {
            clearTimeout(this.reconnectTimer);
        }
        if (this.socket) {
            this.socket.close();
            this.socket = null;
        }
    }
}

// Export as global
window.WebSocketManager = WebSocketManager;
