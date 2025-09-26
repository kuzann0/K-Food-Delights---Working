# KFood Delights System

A real-time food ordering and inventory management system.

## System Requirements

- PHP 7.4 or higher
- MySQL 5.7 or higher
- Composer
- Node.js (for WebSocket client)
- XAMPP (or similar PHP development environment)

## Installation

1. Clone the repository:

```bash
git clone <repository-url>
cd kfood-delights
```

2. Install PHP dependencies:

```bash
composer install
```

3. Configure your environment:

   - Copy `config/app.php.example` to `config/app.php`
   - Copy `config/database.php.example` to `config/database.php`
   - Copy `config/websocket.php.example` to `config/websocket.php`
   - Update the configuration files with your settings

4. Set up the database:

   - Create a new MySQL database
   - Import the schema from `sql/schema.sql`

5. Set up the logging directory:

```bash
mkdir -p logs/websocket
chmod 777 logs/websocket
```

6. Start the WebSocket server:

```bash
php bin/websocket-server.php
```

# name ng database is 'k_food_delights'

7. For development, you can use XAMPP's built-in PHP server:

```bash
cd public
php -S localhost:8000
```

## Project Structure

- `/src` - Source code files
  - `/Core` - Core system components
  - `/WebSocket` - WebSocket server implementation
  - `/Api` - API endpoints
- `/config` - Configuration files
- `/public` - Public-facing files
- `/bin` - Command-line scripts
- `/tests` - Test files
- `/logs` - Log files
- `/sql` - SQL schema and migrations

## Development

1. Run tests:

```bash
composer test
```

2. Static analysis:

```bash
composer check
```

3. Code style checks:

```bash
composer cs
```

4. Fix code style:

```bash
composer fix
```

## Security

- All WebSocket connections must be authenticated
- JWT tokens are used for authentication
- SSL/TLS encryption is supported for production
- Input validation and sanitization is implemented
- Prepared statements are used for all database queries

## Contributing

1. Create a new branch for each feature
2. Write tests for new features
3. Ensure all tests pass
4. Submit a pull request

## License

This project is proprietary software. All rights reserved.
