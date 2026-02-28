<?php
// Veritabanı kurulum scripti
$host = 'localhost';
$user = 'root';
$pass = '';

try {
    $pdo = new PDO("mysql:host=$host;charset=utf8mb4", $user, $pass, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION
    ]);
    
    $sql = file_get_contents(__DIR__ . '/db_setup.sql');
    
    // Split by semicolons but handle multi-line inserts
    $statements = [];
    $current = '';
    foreach (explode("\n", $sql) as $line) {
        $trimmed = trim($line);
        if ($trimmed === '' || strpos($trimmed, '--') === 0) continue;
        $current .= $line . "\n";
        if (substr($trimmed, -1) === ';') {
            $statements[] = $current;
            $current = '';
        }
    }
    
    $count = 0;
    foreach ($statements as $stmt) {
        $stmt = trim($stmt);
        if (empty($stmt)) continue;
        try {
            $pdo->exec($stmt);
            $count++;
        } catch (PDOException $e) {
            echo "UYARI: " . $e->getMessage() . "<br>\n";
        }
    }
    
    echo "<h1 style='color:green'>✅ Veritabanı başarıyla kuruldu!</h1>";
    echo "<p>$count sorgu çalıştırıldı.</p>";
    echo "<p><a href='index.html'>Siteye Git →</a></p>";
    
} catch (PDOException $e) {
    echo "<h1 style='color:red'>❌ Hata</h1>";
    echo "<p>" . $e->getMessage() . "</p>";
}
