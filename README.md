# E-Commerce Store (PHP & MySQL)

## Run with XAMPP
1. Copy this folder into `C:\xampp\htdocs\ecommerce-store\`.
2. Start **Apache** and **MySQL** in the XAMPP Control Panel.
3. Open [phpMyAdmin](http://localhost/phpmyadmin), choose **Import**, select `database.sql`, and import it. The script creates `ecommerce_store` and sample products.
4. Visit [http://localhost/ecommerce-store/index.php](http://localhost/ecommerce-store/index.php).

The default connection in `config/db.php` uses `127.0.0.1`, database `ecommerce_store`, user `root`, and an empty password, matching a default XAMPP setup. Override these with `DB_HOST`, `DB_NAME`, `DB_USER`, and `DB_PASS` when needed.

## Administrator access

No default administrator password is created. Generate a password hash with PHP:

```bash
php -r "echo password_hash('CHOOSE_A_PASSWORD', PASSWORD_DEFAULT), PHP_EOL;"
```

Insert the generated hash in phpMyAdmin:

```sql
INSERT INTO users (name, email, password_hash, role)
VALUES ('Store Admin', 'admin@example.com', 'PASTE_GENERATED_HASH_HERE', 'admin');
```

Then sign in at `admin/add_product.php`. Do not use a plain-text password in the database.

Product image files are optional; if you add images, place them under an `assets/` directory and store their relative paths in `products.image`.

This is a local development/demo store. Checkout records an offline order; it does not process payments.

PHP and XAMPP are not installed locally, so `php -l` and live MySQL testing were not run.