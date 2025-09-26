<?php
class WebSocketClient {
    private $host;
    private $port;
    private $path;
    private $socket;
    
    public function __construct($host = '127.0.0.1', $port = 8080, $path = '/ws') {
        $this->host = $host;
        $this->port = $port;
        $this->path = $path;
    }
    
    public function send($data) {
        try {
            $addr = "tcp://{$this->host}:{$this->port}";
            $this->socket = stream_socket_client($addr, $errno, $errstr);
            
            if (!$this->socket) {
                throw new Exception("Failed to connect: $errstr ($errno)");
            }
            
            // WebSocket handshake
            $key = base64_encode(openssl_random_pseudo_bytes(16));
            $headers = "GET {$this->path} HTTP/1.1\r\n";
            $headers .= "Host: {$this->host}:{$this->port}\r\n";
            $headers .= "Upgrade: websocket\r\n";
            $headers .= "Connection: Upgrade\r\n";
            $headers .= "Sec-WebSocket-Key: $key\r\n";
            $headers .= "Sec-WebSocket-Version: 13\r\n\r\n";
            
            fwrite($this->socket, $headers);
            $response = fread($this->socket, 1024);
            
            if (strpos($response, ' 101 ') === false || strpos($response, 'Switching Protocols') === false) {
                throw new Exception("WebSocket handshake failed");
            }
            
            // Send the actual data
            $encodedData = $this->encodeData($data);
            fwrite($this->socket, $encodedData);
            
            return true;
        } catch (Exception $e) {
            error_log("WebSocket error: " . $e->getMessage());
            return false;
        } finally {
            if ($this->socket) {
                fclose($this->socket);
            }
        }
    }
    
    private function encodeData($payload) {
        $payloadLength = strlen($payload);
        
        // Basic frame header
        $frame = chr(129); // FIN + TEXT frame
        
        // Payload length
        if ($payloadLength <= 125) {
            $frame .= chr($payloadLength);
        } elseif ($payloadLength <= 65535) {
            $frame .= chr(126) . pack('n', $payloadLength);
        } else {
            $frame .= chr(127) . pack('J', $payloadLength);
        }
        
        // Add payload
        $frame .= $payload;
        
        return $frame;
    }
}