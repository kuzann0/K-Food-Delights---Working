const express = require("express");
const { WebSocketServer } = require("ws");
const http = require("http");
const cors = require("cors");

const app = express();
const port = process.env.PORT || 8080;

// Enable CORS and JSON parsing
app.use(cors());
app.use(express.json());

// Create HTTP server
const server = http.createServer(app);

// Create WebSocket server
const wss = new WebSocketServer({ server });

// Store connected clients
const clients = new Set();

// WebSocket connection handler
wss.on("connection", (ws) => {
  console.log("New client connected");
  clients.add(ws);

  // Handle client disconnection
  ws.on("close", () => {
    console.log("Client disconnected");
    clients.delete(ws);
  });
});

// Broadcast endpoint
app.post("/broadcast", (req, res) => {
  const message = req.body;

  if (!message) {
    return res.status(400).json({ error: "No message provided" });
  }

  // Broadcast to all connected clients
  const data = JSON.stringify(message);
  clients.forEach((client) => {
    if (client.readyState === WebSocketServer.OPEN) {
      client.send(data);
    }
  });

  res.json({ success: true, clientCount: clients.size });
});

// Health check endpoint
app.get("/health", (req, res) => {
  res.json({ status: "ok", connections: clients.size });
});

server.listen(port, () => {
  console.log(`WebSocket server running on port ${port}`);
});
