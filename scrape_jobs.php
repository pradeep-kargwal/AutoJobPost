<?php
/**
 * scrape_jobs.php
 * ---------------
 * Scrapes FreshersHunt job listings, extracts HTML content, and stores in MySQL.
 *
 * Cron: 0 14 * * * php /path/to/scrape_jobs.php >> /path/to/logs/scrape.log 2>&1
 */

// 
// CONFIGURATION
// 
define('DB_HOST', 'localhost');
define('DB_NAME', 'autojobpost');
define('DB_USER', 'jobsync');
define('DB_PASS', 'jobsync_pass_123');
define('DB_CHARSET', 'utf8mb4');

define('BASE_URL', 'https://freshershunt.in/off-campus-drive-jobs/off-campus-drive/');
define('USER_AGENT', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36');
define('LOG_FILE', dirname(__FILE__) . '/scrape_jobs.log');

// Set timezone
date_default_timezone_set('Asia/Kolkata');

// 
// GLOBAL CSS STORAGE
// 
$GLOBALS['content_css'] = null;

// 
// LOGGING FUNCTION
// 
function log_msg(string $msg): void
{
    $timestamp = date('Y-m-d H:i:s');
    $log_entry = "[$timestamp] $msg" . PHP_EOL;
    echo $log_entry;
    file_put_contents(LOG_FILE, $log_entry, FILE_APPEND);
}

// 
// DATABASE CONNECTION
// 
function get_db(): PDO
{
    static $pdo = null;
    if ($pdo === null) {
        $dsn = sprintf('mysql:host=%s;dbname=%s;charset=%s', DB_HOST, DB_NAME, DB_CHARSET);
        $pdo = new PDO($dsn, DB_USER, DB_PASS, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ]);
        $pdo->exec("SET NAMES utf8mb4");
    }
    return $pdo;
}

// 
// cURL REQUEST HELPER
// 
function fetch_url(string $url): ?string
{
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 15,
        CURLOPT_USERAGENT => USER_AGENT,
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_SSL_VERIFYPEER => false,
        CURLOPT_ENCODING => 'UTF-8',
    ]);
    
    $response = curl_exec($ch);
    $http_code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    
    if ($http_code !== 200 || $response === false) {
        return null;
    }
    
    // Detect and fix encoding to UTF-8
    if (preg_match('/charset=["\']?([a-zA-Z0-9\-]+)/i', $response, $m)) {
        $charset = strtolower($m[1]);
    } else {
        $charset = 'utf-8';
    }
    if ($charset !== 'utf-8') {
        $response = mb_convert_encoding($response, 'UTF-8', $charset);
    }
    
    return $response;
}

// 
// GET TODAY'S DATE IN ASIA/KOLKATA (TEST: fixed to 2026-05-15)
// 
function get_today_date(): string
{
    return '2026-05-15';
}

// 
// HELPER: Remove nodes from DOM using XPath
// 
function remove_nodes(DOMXPath $xpath, string $query): void {
    $nodes = $xpath->query($query);
    foreach ($nodes as $node) {
        $node->parentNode->removeChild($node);
    }
}

// 
// CLEAN HTML CONTENT - DOMDocument + DOMXPath version
// 
function clean_html(string $html): string {
    $dom = new DOMDocument('1.0', 'UTF-8');
    libxml_use_internal_errors(true);
    $dom->loadHTML('<?xml encoding="UTF-8">' . $html);
    libxml_clear_errors();
    $xpath = new DOMXPath($dom);

    // 2a - Remove scripts
    remove_nodes($xpath, '//script');

    // 2b - Remove iframes
    remove_nodes($xpath, '//iframe');

    // 2c - Remove noscript tags
    remove_nodes($xpath, '//noscript');

    // 2d - Remove HTML comments
    $comments = $xpath->query('//comment()');
    foreach ($comments as $comment) {
        $comment->parentNode->removeChild($comment);
    }

    // 2e - Remove ad blocks (adsbygoogle)
    remove_nodes($xpath, '//ins[contains(@class,"adsbygoogle")]');

    // 2f - Remove code blocks (Telegram / WhatsApp join buttons)
    remove_nodes($xpath, '//*[contains(@class,"code-block")]');

    // 2g - Remove Table of Contents block
    remove_nodes($xpath, '//*[@id="ez-toc-container"] | //*[contains(@class,"ez-toc")]');

    // 2h - Remove rating widget
    remove_nodes($xpath, 
        '//*[@class="rmp-rating"] | 
         //*[contains(@class,"rate-my-post")] | 
         //*[@id="rmp-rating"] |
         //*[contains(@class,"rmp-container")]'
    );

    // 2i - Remove everything from "Company Interview Experiences" heading onwards
    $cutoff_nodes = $xpath->query(
        '//h2[contains(text(),"Company Interview Experiences")] | 
         //h3[contains(text(),"Company Interview Experiences")]'
    );
    if ($cutoff_nodes->length > 0) {
        $cutoff = $cutoff_nodes->item(0);
        $to_remove = [$cutoff];
        $sibling = $cutoff->nextSibling;
        while ($sibling) {
            $to_remove[] = $sibling;
            $sibling = $sibling->nextSibling;
        }
        foreach ($to_remove as $node) {
            if ($node->parentNode) {
                $node->parentNode->removeChild($node);
            }
        }
    }

    // 2j - Remove "Also Read" sections (safety net if appears before cutoff)
    $also_read = $xpath->query(
        '//h2[contains(text(),"Also Read")] | 
         //h3[contains(text(),"Also Read")]'
    );
    if ($also_read->length > 0) {
        $cutoff = $also_read->item(0);
        $to_remove = [$cutoff];
        $sibling = $cutoff->nextSibling;
        while ($sibling) {
            $to_remove[] = $sibling;
            $sibling = $sibling->nextSibling;
        }
        foreach ($to_remove as $node) {
            if ($node->parentNode) {
                $node->parentNode->removeChild($node);
            }
        }
    }

    // 3 - Fix image src from data-lazy-src + pick best from srcset
    $imgs = $xpath->query('//img');
    foreach ($imgs as $img) {
        $lazy = $img->getAttribute('data-lazy-src');
        if ($lazy) {
            $img->setAttribute('src', $lazy);
        }
        $srcset = $img->getAttribute('srcset') ?: $img->getAttribute('data-lazy-srcset');
        if ($srcset) {
            $sources = [];
            foreach (explode(',', $srcset) as $entry) {
                $parts = preg_split('/\s+/', trim($entry));
                $w = isset($parts[1]) ? (int)$parts[1] : 0;
                $sources[$w] = $parts[0];
            }
            krsort($sources);
            $best = $sources[1024] ?? reset($sources);
            $img->setAttribute('src', $best);
        }
        $img->removeAttribute('width');
        $img->removeAttribute('height');
        $img->removeAttribute('data-lazy-src');
        $img->removeAttribute('data-lazy-srcset');
        $img->removeAttribute('data-lazy-sizes');
        $img->removeAttribute('data-ll-status');
    }

    // 4 - Extract cleaned inner HTML of entry-content
    $content_node = $xpath->query(
        '//div[contains(@class,"entry-content") and @itemprop="text"]'
    )->item(0);

    $clean_html = '';
    if ($content_node) {
        foreach ($content_node->childNodes as $child) {
            $clean_html .= $dom->saveHTML($child);
        }
    }

    // 5 - Replace social links and text
    $clean_html = str_replace('https://t.me/freshershunt', 'https://t.me/GrowWITHPRADEEP', $clean_html);
    $clean_html = str_replace('https://freshershunt.in/WhatsApp', 'https://whatsapp.com/channel/0029VbCmiPK9sBI2oxavrL41', $clean_html);
    $clean_html = str_replace('https://www.instagram.com/kareerpath.in/', 'https://www.instagram.com/upskill_with_pradeep', $clean_html);
    $clean_html = str_replace('Stay Connected with Freshershunt', 'Stay Connected with us', $clean_html);
    $clean_html = str_replace('Follow @kareerpath.in on Instagram', 'Follow us', $clean_html);
    $clean_html = preg_replace(
        '/Note: freshershunt\.in is a job information platform\. We are not the recruiter\.<br>\s*Always verify details on the official company careers page before applying\./i',
        'Note: We are a job information platform, not the recruiter.',
        $clean_html
    );

    return trim($clean_html);
}

// 
// STEP 1 - SCRAPE LISTING PAGES
// 
function scrape_listings(): array
{
    $today = get_today_date();
    $all_posts = [];
    $page = 1;
    $keep_scraping = true;
    
    while ($keep_scraping) {
        $url = $page === 1 ? BASE_URL : BASE_URL . "page/$page/";
        
        log_msg("Scraping page: $url");
        
        $html = fetch_url($url);
        if ($html === null) {
            log_msg("ERROR: Failed to fetch page $url");
            break;
        }
        
        $dom = new DOMDocument();
        @$dom->loadHTML($html);
        $xpath = new DOMXPath($dom);
        
        $articles = $dom->getElementsByTagName('article');
        $today_count = 0;
        
        foreach ($articles as $article) {
            $title_link = $xpath->query('.//h2[@class="entry-title"]/a', $article);
            if ($title_link->length === 0) continue;
            
            $job_url = $title_link->item(0)->getAttribute('href');
            $job_title = trim($title_link->item(0)->textContent);
            
            $time_tag = $xpath->query('.//time', $article);
            if ($time_tag->length === 0) continue;
            
            $datetime = $time_tag->item(0)->getAttribute('datetime');
            $post_date = substr($datetime, 0, 10);
            
            if ($post_date === $today) {
                $all_posts[] = [
                    'url' => $job_url,
                    'title' => $job_title,
                    'date' => $post_date
                ];
                $today_count++;
            } else {
                $keep_scraping = false;
            }
        }
        
        log_msg("Posts found today on page $page: $today_count");
        
        if (!$keep_scraping) {
            break;
        }
        
        $page++;
        sleep(1);
    }
    
    return $all_posts;
}

// 
// STEP 2 - SCRAPE INDIVIDUAL JOB POST
// 
function scrape_job_post(string $post_url): ?array {
    log_msg("Fetching job post: $post_url");
    
    $html = fetch_url($post_url);
    if ($html === null) {
        log_msg("ERROR: Failed to fetch job post $post_url");
        return null;
    }
    
    $dom = new DOMDocument();
    libxml_use_internal_errors(true);
    $dom->loadHTML('<?xml encoding="UTF-8">' . $html);
    libxml_clear_errors();
    $xpath = new DOMXPath($dom);
    
    // Extract entry-content div for raw HTML
    $content_div = $xpath->query('.//div[@class="entry-content"]')->item(0);
    if ($content_div === null) {
        log_msg("ERROR: No entry-content found in $post_url");
        return null;
    }
    
    $raw_html = '';
    foreach ($content_div->childNodes as $child) {
        $raw_html .= $dom->saveHTML($child);
    }
    
    // Get cleaned HTML
    $cleaned_html = clean_html($raw_html);
    
    // 5 - Extract apply_url using XPath
    $apply_nodes = $xpath->query(
        '//a[@target="_blank" and 
            not(contains(@href,"freshershunt.in")) and
            contains(translate(text(),"APPLY NOW","apply now"),"apply now")]'
    );
    $apply_url = $apply_nodes->length > 0 
        ? $apply_nodes->item(0)->getAttribute('href') 
        : null;
    
    // 5 - Extract featured_image using XPath (from srcset for best quality)
    $img_nodes = $xpath->query(
        '//div[contains(@class,"entry-content")]//img[1]'
    );
    $featured_image = null;
    if ($img_nodes->length > 0) {
        $img = $img_nodes->item(0);
        $srcset = $img->getAttribute('data-lazy-srcset') ?: $img->getAttribute('srcset');
        if ($srcset) {
            $sources = [];
            foreach (explode(',', $srcset) as $entry) {
                $parts = preg_split('/\s+/', trim($entry));
                if (isset($parts[0])) {
                    $url = $parts[0];
                    $w = isset($parts[1]) ? (int)$parts[1] : 0;
                    $sources[$w] = $url;
                }
            }
            krsort($sources);
            $featured_image = $sources[1024] ?? reset($sources);
        } else {
            $featured_image = $img->getAttribute('src');
        }
    }
    
    // 5 - Extract job_details table using XPath
    $rows = $xpath->query(
        '//div[contains(@class,"entry-content")]//table//tr'
    );
    $job_details = [];
    foreach ($rows as $row) {
        $cells = $row->getElementsByTagName('td');
        if ($cells->length >= 2) {
            $key = trim($cells->item(0)->textContent);
            $val = trim($cells->item(1)->textContent);
            if ($key) $job_details[$key] = $val;
        }
    }
    
    // 5 - Extract meta_description using XPath
    $first_p = $xpath->query(
        '//div[contains(@class,"entry-content") and @itemprop="text"]//p[1]'
    )->item(0);
    $meta_description = $first_p 
        ? mb_substr(trim($first_p->textContent), 0, 160) 
        : null;
    
    return [
        'raw_html' => $cleaned_html,
        'apply_url' => $apply_url,
        'featured_image' => $featured_image,
        'job_details' => !empty($job_details) ? $job_details : null,
        'meta_description' => $meta_description
    ];
}

// 
// CHECK DUPLICATE
// 
function is_duplicate(string $source_url): bool
{
    $stmt = get_db()->prepare('SELECT id FROM synced_jobs WHERE source_url = ? LIMIT 1');
    $stmt->execute([$source_url]);
    return (bool) $stmt->fetch();
}

// 
// INSERT JOB
// 
function insert_job(string $title, string $slug, string $raw_html, ?string $apply_url, ?string $featured_image, ?array $job_details, ?string $meta_description, string $source_url): int
{
    $stmt = get_db()->prepare(
        'INSERT INTO jobs (title, slug, meta_description, description, raw_html, job_details, featured_image, apply_url, source_url, status, created_at)
         VALUES (:title, :slug, :meta_description, :description, :raw_html, :job_details, :featured_image, :apply_url, :source_url, :status, NOW())'
    );
    $stmt->execute([
        ':title' => $title,
        ':slug' => $slug,
        ':meta_description' => $meta_description,
        ':description' => $raw_html,
        ':raw_html' => $raw_html,
        ':job_details' => $job_details ? json_encode($job_details) : null,
        ':featured_image' => $featured_image,
        ':apply_url' => $apply_url,
        ':source_url' => $source_url,
        ':status' => 'published'
    ]);

    $job_id = (int) get_db()->lastInsertId();

    $stmt2 = get_db()->prepare(
        'INSERT INTO synced_jobs (source_url, job_id, synced_at)
         VALUES (:source_url, :job_id, NOW())'
    );
    $stmt2->execute([':source_url' => $source_url, ':job_id' => $job_id]);

    return $job_id;
}

// 
// MAIN EXECUTION
// 
try {
    log_msg('Starting job scraping...');
    
    // Ensure table has required columns (check if column exists first)
    $stmt = get_db()->query("SHOW COLUMNS FROM jobs LIKE 'raw_html'");
    if ($stmt->rowCount() === 0) {
        get_db()->exec("ALTER TABLE jobs ADD COLUMN raw_html LONGTEXT");
    }
    
    $stmt = get_db()->query("SHOW COLUMNS FROM jobs LIKE 'job_details'");
    if ($stmt->rowCount() === 0) {
        get_db()->exec("ALTER TABLE jobs ADD COLUMN job_details JSON");
    }
    
    $stmt = get_db()->query("SHOW COLUMNS FROM jobs LIKE 'featured_image'");
    if ($stmt->rowCount() === 0) {
        get_db()->exec("ALTER TABLE jobs ADD COLUMN featured_image VARCHAR(500)");
    }
    
    $stmt = get_db()->query("SHOW COLUMNS FROM jobs LIKE 'meta_description'");
    if ($stmt->rowCount() === 0) {
        get_db()->exec("ALTER TABLE jobs ADD COLUMN meta_description VARCHAR(160)");
    }
    
    // Step 1: Scrape listing pages
    $posts = scrape_listings();
    log_msg('Total posts found from today: ' . count($posts));
    
    $new_count = 0;
    
    // Step 2 & 3: Process each job
    foreach ($posts as $post) {
        if (is_duplicate($post['url'])) {
            log_msg('Skipped (duplicate): ' . $post['url']);
            continue;
        }
        
        log_msg('Processing: ' . $post['title']);
        
        try {
            $scraped = scrape_job_post($post['url']);
            if ($scraped === null) {
                log_msg('ERROR: Failed to scrape post: ' . $post['url']);
                continue;
            }
            
            sleep(1);
            
            $slug = strtolower(preg_replace('/[^a-z0-9]+/i', '-', $post['title']));
            $slug = trim($slug, '-') . '-' . time();
            
            $job_id = insert_job(
                $post['title'],
                $slug,
                $scraped['raw_html'],
                $scraped['apply_url'],
                $scraped['featured_image'],
                $scraped['job_details'],
                $scraped['meta_description'],
                $post['url']
            );
            
            log_msg("Published job ID $job_id: " . $post['title']);
            $new_count++;
            
        } catch (Exception $e) {
            log_msg('ERROR processing post: ' . $e->getMessage());
        }
    }
    
    log_msg("Done. $new_count new jobs published.");
    
} catch (Exception $e) {
    log_msg('FATAL ERROR: ' . $e->getMessage());
    exit(1);
}