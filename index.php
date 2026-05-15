<?php
/**
 * Job Listing Website
 * Displays all job posts from the database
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

// Get page number for pagination
$page = isset($_GET['page']) ? max(1, (int)$_GET['page']) : 1;
$per_page = 10;
$offset = ($page - 1) * $per_page;

// Fetch total count
$count_stmt = $pdo->query('SELECT COUNT(*) as total FROM jobs WHERE status = "published"');
$total = $count_stmt->fetch()['total'];
$total_pages = ceil($total / $per_page);

// Fetch jobs for current page
$query = sprintf(
    'SELECT id, title, slug, meta_description, featured_image, apply_url, created_at 
     FROM jobs 
     WHERE status = "published" 
     ORDER BY created_at DESC 
     LIMIT %d OFFSET %d',
    (int)$per_page,
    (int)$offset
);
$stmt = $pdo->query($query);
$jobs = $stmt->fetchAll();

// Helper function to format date
function format_date($date) {
    return date('M d, Y', strtotime($date));
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Fresh Job Listings - AutoJobPost</title>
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
        <section class="jobs-section">
            <?php if (empty($jobs)): ?>
                <div class="no-jobs">
                    <h2>No Jobs Found</h2>
                    <p>Check back soon for new job listings!</p>
                </div>
            <?php else: ?>
                <div class="stats">
                    <p>Showing <strong><?php echo count($jobs); ?></strong> of <strong><?php echo $total; ?></strong> jobs</p>
                </div>

                <div class="jobs-grid">
                    <?php foreach ($jobs as $job): ?>
                        <article class="job-card">
                            <?php if ($job['featured_image']): ?>
                                <div class="job-image">
                                    <img src="<?php echo htmlspecialchars($job['featured_image']); ?>" alt="<?php echo htmlspecialchars($job['title']); ?>">
                                </div>
                            <?php endif; ?>
                            
                            <div class="job-header">
                                <h2 class="job-title">
                                    <a href="detail.php?id=<?php echo $job['id']; ?>">
                                        <?php echo htmlspecialchars($job['title']); ?>
                                    </a>
                                </h2>
                                <span class="job-date"><?php echo format_date($job['created_at']); ?></span>
                            </div>

                            <?php if ($job['meta_description']): ?>
                                <div class="job-description">
                                    <?php echo htmlspecialchars($job['meta_description']); ?>
                                </div>
                            <?php endif; ?>

                            <div class="job-footer">
                                <a href="detail.php?id=<?php echo $job['id']; ?>" class="btn-primary">View Details</a>
                            </div>
                        </article>
                    <?php endforeach; ?>
                </div>

                <!-- Pagination -->
                <?php if ($total_pages > 1): ?>
                    <div class="pagination">
                        <?php if ($page > 1): ?>
                            <a href="?page=1" class="page-link">First</a>
                            <a href="?page=<?php echo $page - 1; ?>" class="page-link">← Previous</a>
                        <?php endif; ?>

                        <div class="page-numbers">
                            <?php
                            $start = max(1, $page - 2);
                            $end = min($total_pages, $page + 2);

                            if ($start > 1) echo '<span class="ellipsis">...</span>';

                            for ($i = $start; $i <= $end; $i++):
                            ?>
                                <a href="?page=<?php echo $i; ?>" 
                                   class="page-link <?php echo $i === $page ? 'active' : ''; ?>">
                                    <?php echo $i; ?>
                                </a>
                            <?php endfor; ?>

                            if ($end < $total_pages) echo '<span class="ellipsis">...</span>';
                        ?>
                        </div>

                        <?php if ($page < $total_pages): ?>
                            <a href="?page=<?php echo $page + 1; ?>" class="page-link">Next →</a>
                            <a href="?page=<?php echo $total_pages; ?>" class="page-link">Last</a>
                        <?php endif; ?>
                    </div>
                <?php endif; ?>
            <?php endif; ?>
        </section>
    </main>

    <footer class="footer">
        <div class="container">
            <p>&copy; 2026 Fresh Job Listings. Powered by AutoJobPost</p>
        </div>
    </footer>
</body>
</html>