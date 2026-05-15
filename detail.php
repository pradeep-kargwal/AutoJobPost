<?php
/**
 * Job Detail Page
 * Displays full details of a single job post
 */

// Database configuration
define('DB_HOST', 'localhost');
define('DB_NAME', 'autojobpost');
define('DB_USER', 'jobsync');
define('DB_PASS', 'jobsync_pass_123');
define('DB_CHARSET', 'utf8mb4');

// Connect to database
try {
    $dsn = sprintf('mysql:host=%s;dbname=%s;charset=%s', DB_HOST, DB_NAME, DB_CHARSET);
    $pdo = new PDO($dsn, DB_USER, DB_PASS, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]);
} catch (PDOException $e) {
    die('Database connection failed: ' . $e->getMessage());
}

// Get job ID from URL
$job_id = isset($_GET['id']) ? (int)$_GET['id'] : 0;

if ($job_id === 0) {
    header('Location: index.php');
    exit;
}

// Fetch job details
$stmt = $pdo->prepare(
    'SELECT id, title, slug, meta_description, raw_html, job_details, featured_image, apply_url, status, created_at 
     FROM jobs 
     WHERE id = ? AND status = "published"'
);
$stmt->execute([$job_id]);
$job = $stmt->fetch();

if (!$job) {
    header('HTTP/1.0 404 Not Found');
    die('Job not found');
}

// Helper functions
function format_date($date) {
    return date('F d, Y \a\t g:i A', strtotime($date));
}

function format_date_short($date) {
    return date('M d, Y', strtotime($date));
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo htmlspecialchars($job['title']); ?> - Fresh Job Listings</title>
    <link rel="stylesheet" href="style.css">
</head>
<body>
    <header class="header">
        <div class="container">
            <div class="logo">
                <h1>💼 Fresh Job Listings</h1>
                <p>Latest job opportunities for freshers</p>
            </div>
        </div>
    </header>

    <main class="container">
        <section class="job-detail">
            <a href="index.php" class="back-link">← Back to All Jobs</a>

            <div class="detail-header">
                <h1 class="detail-title"><?php echo htmlspecialchars($job['title']); ?></h1>

                <div class="detail-meta">
                    <span class="meta-item">
                        📅 Posted: <strong><?php echo format_date_short($job['created_at']); ?></strong>
                    </span>
                    <span class="meta-item">
                        ⏰ Full date: <strong><?php echo format_date($job['created_at']); ?></strong>
                    </span>
                </div>
            </div>

            <?php if ($job['featured_image']): ?>
                <div class="job-image-large">
                    <img src="<?php echo htmlspecialchars($job['featured_image']); ?>" alt="<?php echo htmlspecialchars($job['title']); ?>">
                </div>
            <?php endif; ?>

            <div class="detail-content">
                <?php echo $job['raw_html']; ?>
            </div>

            <div class="detail-actions">
                <?php if ($job['apply_url']): ?>
                    <a href="<?php echo htmlspecialchars($job['apply_url']); ?>" 
                       target="_blank" 
                       class="btn-primary">
                        Apply Now →
                    </a>
                <?php endif; ?>
                <a href="index.php" class="btn-secondary">← Back to All Jobs</a>
            </div>
        </section>
    </main>

    <footer class="footer">
        <div class="container">
            <p>&copy; 2026 Fresh Job Listings. Powered by AutoJobPost</p>
        </div>
    </footer>
</body>
</html>