-- Runs only on the first start (empty docker/mysql/dbdata).
-- `liveemeraldcoast` and its user come from MYSQL_DATABASE/MYSQL_USER. The Pest
-- suite runs against its own database with its own user, which has no access
-- to the dev database (.env.testing). `php artisan test --parallel` creates
-- one database per process, `liveemeraldcoast_test_test_<n>`: the second grant
-- lets the test user create and drop those. Dev-only credentials.
CREATE DATABASE IF NOT EXISTS liveemeraldcoast_test CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER IF NOT EXISTS 'liveemeraldcoast_test'@'%' IDENTIFIED BY 'secret';
GRANT ALL PRIVILEGES ON liveemeraldcoast_test.* TO 'liveemeraldcoast_test'@'%';
GRANT ALL PRIVILEGES ON `liveemeraldcoast\_test\_%`.* TO 'liveemeraldcoast_test'@'%';
FLUSH PRIVILEGES;
