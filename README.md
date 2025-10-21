# Spreadsheet Parser

PHP 8 application for uploading and searching through CSV, XLS, and XLSX files using PhpSpreadsheet. Built with Podman on RHEL UBI9 for containerized deployment on MacOS.

## Features

- Upload CSV, XLS, and XLSX files (up to 50 MB)
- Search through all sheets and rows
- Display complete matching rows with highlighted search terms
- Support for multiple sheets
- Clean, modern web interface

## Requirements

- Podman Desktop (or Podman CLI + podman-compose)
- MacOS

## Installation

### 1. Install Podman (if not already installed)

```bash
brew install podman podman-compose
```

### 2. Start Podman Machine

```bash
podman machine init
podman machine start
```

### 3. Clone/Download the Project

```bash
cd spreadsheet-parser
```

### 4. Build and Run

```bash
podman-compose up --build
```

The application will be available at: **http://localhost:8080**

## Usage

### 1. Upload a Spreadsheet

- Navigate to http://localhost:8080
- Click "Choose File" and select a CSV, XLS, or XLSX file
- Click "Upload & Process"

### 2. Search

- Enter your search term in the search box
- Click "Search"
- All matching rows will be displayed with:
  - Sheet name
  - Row number
  - Complete row data (all columns)
  - Highlighted matching cells

## Project Structure

```
spreadsheet-parser/
├── Containerfile           # RHEL UBI9 + PHP 8.3 + Apache
├── podman-compose.yml      # Podman orchestration
├── composer.json           # PHP dependencies
├── public/
│   ├── index.php          # Upload form
│   ├── process.php        # File upload handler
│   └── search.php         # Search interface
├── uploads/               # Uploaded files (gitignored)
└── vendor/                # Composer dependencies (gitignored)
```

## Commands

### Start the application

```bash
podman-compose up
```

### Start in background

```bash
podman-compose up -d
```

### View logs

```bash
podman-compose logs -f
```

### Stop the application

```bash
podman-compose down
```

### Rebuild after changes

```bash
podman-compose up --build
```

## Development

### Install dependencies manually

```bash
podman-compose exec php-spreadsheet composer install
```

### Access container shell

```bash
podman exec -it spreadsheet-parser bash
```

## File Upload Limits

- Maximum file size: **50 MB**
- Supported formats: **CSV, XLS, XLSX**
- Memory limit: **256 MB**

## Technical Details

- **Base Image**: Red Hat UBI9 (Universal Base Image)
- **OS**: RHEL 9 compatible
- **PHP Version**: 8.3 (Remi repository)
- **Web Server**: Apache httpd 2.4
- **Library**: PhpSpreadsheet 2.x
- **Container Runtime**: Podman

## Troubleshooting

### Port already in use

If port 8080 is already in use, edit `podman-compose.yml` and change:

```yaml
ports:
  - "8081:80"  # Change 8080 to 8081 or any available port
```

### Permission issues

If you encounter permission issues with uploads:

```bash
podman-compose exec php-spreadsheet chown -R apache:apache /var/www/html/uploads
```

### Clear uploaded files

```bash
rm -rf uploads/*
touch uploads/.gitkeep
```

## License

MIT
