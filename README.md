# E-Commerce Store (PHP & MySQL)

## Run locally with PHP's development server

1. Make sure your existing MySQL server is running on port `3306`.
2. Import `database.sql` into MySQL if you have not already. It creates `ecommerce_store`, its tables, and sample products.
3. Open the existing local `.env` file and enter your existing MySQL username/password there. If `.env` is missing, create it from the example:

   ```powershell
   if (!(Test-Path .env)) { Copy-Item .env.example .env }
   ```

   Edit `.env` to match your local server, for example:

   ```dotenv
   DB_HOST=127.0.0.1
   DB_NAME=ecommerce_store
   DB_USER=root
   DB_PASS=your-local-mysql-password
   ```

   Do not commit or share the real `.env` file.
4. In the VS Code terminal, run:

   ```powershell
   Set-Location 'D:\Intern\personal\03-ecommerce-php-mysql'
   & 'C:\xampp\php\php.exe' -S localhost:8000
   ```

5. Open [http://localhost:8000/index.php](http://localhost:8000/index.php). Stop the development server with `Ctrl+C`.

`config/db.php` loads `.env` itself because PHP does not automatically load it. Existing process environment variables take precedence over values in `.env`. PHP's `mysqli` extension is required.

## Administrator access

No default administrator password is created. Generate a password hash with PHP:

```bash
C:\xampp\php\php.exe -r "echo password_hash('CHOOSE_A_PASSWORD', PASSWORD_DEFAULT), PHP_EOL;"
```

Insert the generated hash in phpMyAdmin:

```sql
INSERT INTO users (name, email, password_hash, role)
VALUES ('Store Admin', 'admin@example.com', 'PASTE_GENERATED_HASH_HERE', 'admin');
```

Then sign in at `admin/add_product.php`. Do not use a plain-text password in the database.

Product image files are optional; if you add images, place them under an `assets/` directory and store their relative paths in `products.image`.

This is a local development/demo store. Checkout records an offline order; it does not process payments.

PHP 8.6.1 and the `mysqli` extension are required. To check PHP syntax in PowerShell, run:

```powershell
Get-ChildItem -Recurse -Filter *.php | ForEach-Object { & 'C:\xampp\php\php.exe' -l $_.FullName }
```

Live database access depends on the existing MySQL service, database import, and local account credentials.

## Store and admin pages

The storefront, shopping cart, and admin area share a responsive navy, white, and blue design. Sign in at `admin/add_product.php` with an administrator account created above. The dashboard reads product, order, and user counts from MySQL; paid sales only include orders whose status is `Paid`. The Products section supports adding, editing, and deleting products. Orders and Users are read-only views of existing database records.

Product deletion is an administrator-only, CSRF-protected POST action. Order-item snapshots remain available because the schema sets a deleted product reference to `NULL` rather than deleting the order snapshot.