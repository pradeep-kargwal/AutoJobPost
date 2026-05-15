# AutoJobPost

PHP job scraping system that scrapes FreshersHunt directly, cleans HTML via DOMDocument, and displays jobs on a website.

## Features

- Scrapes FreshersHunt job listings daily
- Cleans HTML using DOMDocument + DOMXPath (no regex)
- Stores cleaned HTML in MySQL
- Displays jobs with featured images and apply links

## Setup

1. Configure database in `scrape_jobs.php` and `detail.php`
2. Run `setup.sql` to create tables
3. Set up cron: `0 14 * * * php /path/to/scrape_jobs.php`

## Files

- `scrape_jobs.php` - Main scraping script
- `detail.php` - Job detail page
- `index.php` - Job listing page
- `style.css` - Styling
- `setup.sql` - Database schema