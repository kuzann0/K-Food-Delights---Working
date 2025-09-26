<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Database Error - K-Food Delights</title>
    <style>
        body {
            font-family: Arial, sans-serif;
            line-height: 1.6;
            margin: 0;
            padding: 20px;
            background: #f8f9fa;
        }
        .error-container {
            max-width: 600px;
            margin: 50px auto;
            padding: 20px;
            background: white;
            border-radius: 8px;
            box-shadow: 0 2px 4px rgba(0,0,0,0.1);
        }
        h1 {
            color: #dc3545;
            margin-top: 0;
        }
        .error-message {
            background: #fff3cd;
            border: 1px solid #ffeeba;
            padding: 15px;
            border-radius: 4px;
            color: #856404;
            margin: 20px 0;
        }
        .help-text {
            color: #666;
            font-size: 0.9em;
        }
    </style>
</head>
<body>
    <div class="error-container">
        <h1>Database Connection Error</h1>
        <div class="error-message">
            We're having trouble connecting to our database. This could be due to:
            <ul>
                <li>Database server is not running</li>
                <li>Incorrect database credentials</li>
                <li>Network connectivity issues</li>
            </ul>
        </div>
        <div class="help-text">
            <p>Please try the following:</p>
            <ol>
                <li>Refresh the page</li>
                <li>Check if your XAMPP/MySQL service is running</li>
                <li>Contact the system administrator if the problem persists</li>
            </ol>
            <p>Error Reference: <?php echo date('YmdHis'); ?></p>
        </div>
    </div>
</body>
</html>