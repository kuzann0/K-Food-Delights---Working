<!-- Inventory Analytics Dashboard -->
<div class="row mt-4">
    <div class="col-12">
        <div class="card">
            <div class="card-header">
                <h5 class="card-title">
                    <i class="fas fa-chart-line"></i> Inventory Analytics
                </h5>
            </div>
            <div class="card-body">
                <div class="row">
                    <!-- Trend Chart -->
                    <div class="col-md-6">
                        <div class="chart-container" style="position: relative; height:300px;">
                            <canvas id="trendChart"></canvas>
                        </div>
                    </div>
                    <!-- Usage Pattern Chart -->
                    <div class="col-md-6">
                        <div class="chart-container" style="position: relative; height:300px;">
                            <canvas id="usageChart"></canvas>
                        </div>
                    </div>
                </div>
                
                <!-- Predictive Analytics Summary -->
                <div class="row mt-4">
                    <div class="col-md-6">
                        <div class="card">
                            <div class="card-header">
                                <h6 class="mb-0">Inventory Predictions</h6>
                            </div>
                            <div class="card-body">
                                <div id="predictive-summary"></div>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-6">
                        <div class="card">
                            <div class="card-header">
                                <h6 class="mb-0">Peak Hours Analysis</h6>
                            </div>
                            <div class="card-body">
                                <div id="peak-hours-summary"></div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Required Scripts -->
<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
<script src="/js/inventory-analytics.js"></script>

<style>
.predictive-alert {
    margin-top: 15px;
    border-left: 4px solid #ffc107;
}

.predictive-item {
    padding: 10px 0;
    border-bottom: 1px solid rgba(0,0,0,0.1);
}

.predictive-item:last-child {
    border-bottom: none;
}

.chart-container {
    margin-bottom: 20px;
}

#peak-hours-summary, #predictive-summary {
    max-height: 300px;
    overflow-y: auto;
}

.status-badge {
    display: inline-block;
    padding: 0.25em 0.6em;
    border-radius: 10px;
    font-size: 0.85em;
    font-weight: 500;
}

.trend-indicator {
    display: inline-block;
    margin-left: 5px;
}

.trend-up { color: #dc3545; }
.trend-down { color: #28a745; }
</style>