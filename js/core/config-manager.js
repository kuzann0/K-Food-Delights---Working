// config-manager.js
const ConfigManager = {
  config: {
    websocket: {
      protocol: window.location.protocol === "https:" ? "wss:" : "ws:",
      host: window.location.hostname,
      port: 8080,
      endpoint: "/ws",
    },
    ajax: {
      baseUrl: "/api",
      timeout: 10000,
      retryAttempts: 3,
    },
  },

  init(customConfig = {}) {
    this.config = this.mergeConfig(this.config, customConfig);
    return this;
  },

  mergeConfig(base, custom) {
    for (const key in custom) {
      if (typeof custom[key] === "object" && custom[key] !== null) {
        base[key] = this.mergeConfig(base[key] || {}, custom[key]);
      } else {
        base[key] = custom[key];
      }
    }
    return base;
  },

  getWebSocketUrl() {
    const { protocol, host, port, endpoint } = this.config.websocket;
    return `${protocol}//${host}:${port}${endpoint}`;
  },

  getAjaxUrl(path) {
    return `${this.config.ajax.baseUrl}${path}`;
  },
};
