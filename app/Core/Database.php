<?php

namespace App\Core;

use PDO;
use PDOException;
use RuntimeException;

class Database
{
    private static $connection;

    public static function connection(): PDO
    {
        if (self::$connection instanceof PDO) {
            return self::$connection;
        }

        $config = require base_path('config/database.php');
        $databasePath = $config['database'];

        if (!is_file($databasePath)) {
            if (PHP_SAPI !== 'cli') {
                throw new RuntimeException('Database is not initialized. Run database/migrate.php first.');
            }
            $previousUmask = umask(0077);
            try {
                // Exclusive creation: never truncate a database created by another process.
                $handle = @fopen($databasePath, 'x');
                if ($handle !== false) {
                    fclose($handle);
                } elseif (!is_file($databasePath)) {
                    throw new RuntimeException('Database file could not be created.');
                }
            } finally {
                umask($previousUmask);
            }
        }

        try {
            self::$connection = new PDO('sqlite:' . $databasePath);
            self::$connection->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
            self::$connection->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
            // FK zorlamasi SQLite'ta connection basinadir; her baglantida acilir.
            self::$connection->exec('PRAGMA foreign_keys = ON');

            /*
             * busy_timeout BILINCLI OLARAK AYARLANMIYOR.
             *
             * PDO_SQLite baglantiya zaten 60000 ms varsayilan busy timeout
             * uygular (PRAGMA busy_timeout ile dogrulandi). Daha dusuk bir
             * deger yazmak es zamanli yazmalarda "database is locked"
             * hatalarini ARTIRIRDI. journal_mode da varsayilan (delete)
             * birakildi; WAL'a gecis olcum yapilmadan degistirilmez ve
             * yedekleme prosedurunu de degistirirdi (bkz. README).
             */

            return self::$connection;
        } catch (PDOException $e) {
            throw new RuntimeException('Database connection failed.');
        }
    }
}
