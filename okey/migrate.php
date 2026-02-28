<?php
// Major Redesign Migration
$pdo = new PDO('mysql:host=localhost;dbname=okey_db;charset=utf8mb4', 'root', '', [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION
]);

$queries = [
    // Sponsor Mekanlar tablosu
    "CREATE TABLE IF NOT EXISTS venues (
        id INT AUTO_INCREMENT PRIMARY KEY,
        name VARCHAR(200) NOT NULL,
        city_id INT NOT NULL,
        district_id INT,
        is_sponsor TINYINT(1) DEFAULT 1,
        created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
        FOREIGN KEY (city_id) REFERENCES cities(id)
    ) ENGINE=InnoDB",

    // Puanlama tablosu
    "CREATE TABLE IF NOT EXISTS ratings (
        id INT AUTO_INCREMENT PRIMARY KEY,
        table_id INT NOT NULL,
        rater_id INT NOT NULL,
        rated_id INT NOT NULL,
        stars INT NOT NULL CHECK (stars BETWEEN 1 AND 5),
        comment TEXT,
        created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
        FOREIGN KEY (table_id) REFERENCES tables_game(id) ON DELETE CASCADE,
        FOREIGN KEY (rater_id) REFERENCES users(id),
        FOREIGN KEY (rated_id) REFERENCES users(id),
        UNIQUE KEY unique_rating (table_id, rater_id, rated_id)
    ) ENGINE=InnoDB",

    // Game type güncelle
    "ALTER TABLE tables_game MODIFY COLUMN game_type ENUM('101','duz_okey','normal','hesabina') NOT NULL DEFAULT '101'",

    // Users tablosuna avg_rating ekle
    "ALTER TABLE users ADD COLUMN avg_rating DECIMAL(3,2) DEFAULT 0.00",
    "ALTER TABLE users ADD COLUMN total_ratings INT DEFAULT 0",
    "ALTER TABLE users ADD COLUMN is_admin TINYINT(1) DEFAULT 0",

    // tables_game tablosuna venue_id ekle
    "ALTER TABLE tables_game ADD COLUMN venue_id INT DEFAULT NULL",
    "ALTER TABLE tables_game ADD COLUMN venue_name VARCHAR(200) DEFAULT NULL",

    // Eski tipleri güncelle
    "UPDATE tables_game SET game_type = '101' WHERE game_type = 'normal'",
    "UPDATE tables_game SET game_type = '101' WHERE game_type = 'hesabina'",
];

$success = 0;
$skip = 0;
foreach ($queries as $sql) {
    try {
        $pdo->exec($sql);
        $success++;
    } catch (PDOException $e) {
        if (strpos($e->getMessage(), 'Duplicate') !== false || strpos($e->getMessage(), 'already exists') !== false) {
            $skip++;
        } else {
            echo "UYARI: " . $e->getMessage() . "<br>\n";
        }
    }
}

echo "<h2 style='color:#00c853'>✅ Migration tamamlandı!</h2>";
echo "<p>$success sorgu çalıştırıldı, $skip atlandı.</p>";
echo "<p><a href='index.html'>Siteye Git →</a></p>";
