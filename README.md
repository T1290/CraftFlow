# CraftFlow

A Web-Based Custom Order and Workshop Operations Management System.

## Technology Stack
- Frontend: HTML5, CSS3, JavaScript
- Backend: PHP
- Database: MySQL / MariaDB
- ORM: Doctrine ORM
- Database Access: Doctrine DBAL (PDO MySQL)
- Local Environment: XAMPP
- Dependency Management: Composer
- Web Server: Apache

## Directory Structure
- frontend/ — HTML, CSS, JS assets and pages
- backend/ — PHP application (config, core, routes, controllers, services, etc.)
- database/ — SQL schema, migrations, queries
- docs/ — SRS, UML, ERD, and advanced database documentation
- tests/ — Unit, functional, integration, security, performance tests
- evidence/ — Screenshots and test evidence

## Setup
1. Install XAMPP (Apache + MySQL + PHP)
2. Run composer install
3. Copy .env.example to .env and configure database credentials
4. Import database/schema.sql into MySQL
5. Point Apache document root to the project folder
