-- Base de datos dedicada para pruebas automatizadas (PHPUnit sobre PG16)
SELECT 'CREATE DATABASE pos_birria_test OWNER pos_birria'
WHERE NOT EXISTS (SELECT FROM pg_database WHERE datname = 'pos_birria_test')\gexec
