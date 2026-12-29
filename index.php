<?php
declare(strict_types=1);

require_once __DIR__ . '/config/bootstrap.php';
require_once __DIR__ . '/config/db.php';

$cart = current_cart();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf_token();

    if (($_POST['action'] ?? '') !== 'add_to_cart') {
        http_response_code(400);
        exit('Invalid request.');
    }

    $productId = post_int('product_id');
    if ($productId === false || $productId < 1) {
        http_response_code(400);
        exit('Invalid product.');
    }

    $statement = $mysqli->prepare('SELECT id FROM products WHERE id = ?');
    $statement->bind_param('i', $productId);
    $statement->execute();
    if (!$statement->get_result()->fetch_assoc()) {
        http_response_code(404);
        exit('Product not found.');
    }

    $cart[$productId] = min(($cart[$productId] ?? 0) + 1, 99);
    $_SESSION['cart'] = $cart;
    header('Location: index.php');
    exit;
}

$query = $_GET['q'] ?? '';
$query = is_string($query) ? substr(trim($query), 0, 100) : '';
$categories = ['Electronics', 'Footwear', 'Apparel'];
$category = $_GET['category'] ?? '';
$category = is_string($category) && in_array($category, $categories, true) ? $category : '';

$conditions = [];
$parameters = [];
$types = '';
if ($query !== '') {
    $conditions[] = '(title LIKE ? OR brand LIKE ? OR description LIKE ?)';
    $like = '%' . $query . '%';
    $parameters = [$like, $like, $like];
    $types .= 'sss';
}
if ($category !== '') {
    $conditions[] = 'category = ?';
    $parameters[] = $category;
    $types .= 's';
}

$sql = 'SELECT id, title, brand, category, price, description, image FROM products';
if ($conditions) {
    $sql .= ' WHERE ' . implode(' AND ', $conditions);
}
$sql .= ' ORDER BY id DESC';

$statement = $mysqli->prepare($sql);
if ($parameters) {
    bind_statement_params($statement, $types, $parameters);
}
$statement->execute();
$products = $statement->get_result()->fetch_all(MYSQLI_ASSOC);
$cartCount = array_sum($cart);
$categoryImages = [
    'Electronics' => 'assets/headphones.svg',
    'Footwear' => 'assets/sneakers.svg',
    'Apparel' => 'assets/hoodie.svg',
];
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <meta name="theme-color" content="#14213d" />
  <title>ShopCatalog — Everyday essentials</title>
  <style>
    :root {
      color-scheme: light;
      --ink: #19231f;
      --muted: #748078;
      --canvas: #f5f4ef;
      --surface: #fff;
      --line: #e8e9e2;
      --green: #245c45;
      --green-dark: #194533;
      --lime: #d7ed9b;
      --shadow: 0 18px 48px rgba(27, 45, 34, 0.08);
    }

    * { box-sizing: border-box; }
    html { scroll-behavior: smooth; }
    body {
      margin: 0;
      background: var(--canvas);
      color: var(--ink);
      font-family: Inter, ui-sans-serif, system-ui, -apple-system, BlinkMacSystemFont, "Segoe UI", sans-serif;
      -webkit-font-smoothing: antialiased;
    }
    a { color: inherit; text-decoration: none; }
    button, input { font: inherit; }
    button:focus-visible, a:focus-visible, input:focus-visible {
      outline: 3px solid #90b95b;
      outline-offset: 3px;
    }
    .page-width { width: min(100% - 64px, 1560px); margin-inline: auto; }

    .site-header {
      position: sticky;
      top: 0;
      z-index: 10;
      background: rgba(245, 244, 239, 0.94);
      border-bottom: 1px solid rgba(25, 35, 31, 0.08);
      backdrop-filter: blur(16px);
    }
    .nav-shell {
      min-height: 82px;
      display: grid;
      grid-template-columns: auto minmax(220px, 1fr) auto;
      align-items: center;
      gap: clamp(24px, 4vw, 72px);
    }
    .brand {
      display: inline-flex;
      align-items: center;
      gap: 11px;
      font-size: 1.18rem;
      font-weight: 800;
      letter-spacing: -0.06em;
      white-space: nowrap;
    }
    .brand-mark {
      display: grid;
      width: 38px;
      height: 38px;
      place-items: center;
      border-radius: 13px;
      color: #fff;
      background: var(--green);
    }
    .search-form { position: relative; width: min(100%, 560px); justify-self: center; }
    .search-form input {
      width: 100%;
      height: 46px;
      padding: 0 52px 0 18px;
      border: 1px solid #e1e3dc;
      border-radius: 999px;
      color: var(--ink);
      background: #fff;
      transition: border-color 160ms ease, box-shadow 160ms ease;
    }
    .search-form input:focus { border-color: #9db59f; box-shadow: 0 0 0 4px rgba(36, 92, 69, 0.08); outline: none; }
    .search-form button {
      position: absolute;
      top: 5px;
      right: 5px;
      display: grid;
      width: 36px;
      height: 36px;
      place-items: center;
      border: 0;
      border-radius: 50%;
      color: #fff;
      background: var(--green);
      cursor: pointer;
    }
    .nav-links { display: flex; align-items: center; gap: clamp(18px, 2vw, 32px); white-space: nowrap; }
    .nav-links > a { color: #505d54; font-size: 0.92rem; font-weight: 650; transition: color 160ms ease; }
    .nav-links > a:hover { color: var(--green); }
    .cart-link { display: inline-flex; align-items: center; gap: 8px; }
    .cart-count {
      display: inline-grid;
      min-width: 22px;
      height: 22px;
      padding-inline: 5px;
      place-items: center;
      border-radius: 99px;
      color: var(--green-dark);
      background: var(--lime);
      font-size: 0.72rem;
      font-weight: 800;
    }

    .hero {
      position: relative;
      display: grid;
      min-height: 410px;
      grid-template-columns: 1.05fr 0.95fr;
      align-items: center;
      overflow: hidden;
      margin-top: 30px;
      padding: clamp(36px, 6vw, 84px);
      border-radius: 30px;
      color: #f9fbf5;
      background:
        radial-gradient(circle at 85% 22%, rgba(218, 241, 161, 0.2), transparent 25%),
        linear-gradient(118deg, #1d4434 0%, #285c43 57%, #366a4c 100%);
      box-shadow: 0 24px 60px rgba(27, 58, 41, 0.13);
    }
    .hero-copy { position: relative; z-index: 2; max-width: 620px; }
    .eyebrow {
      display: inline-flex;
      align-items: center;
      gap: 9px;
      margin-bottom: 22px;
      color: #d9e8ca;
      font-size: 0.76rem;
      font-weight: 750;
      letter-spacing: 0.15em;
      text-transform: uppercase;
    }
    .eyebrow::before { width: 22px; height: 1px; background: var(--lime); content: ""; }
    .hero h1 {
      max-width: 680px;
      margin: 0;
      font-size: clamp(2.65rem, 5vw, 5.2rem);
      line-height: 0.98;
      letter-spacing: -0.075em;
    }
    .hero h1 span { color: var(--lime); }
    .hero-copy > p { max-width: 440px; margin: 22px 0 30px; color: #d1ded3; font-size: 1rem; line-height: 1.7; }
    .hero-cta {
      display: inline-flex;
      min-height: 50px;
      align-items: center;
      gap: 18px;
      padding: 0 20px;
      border-radius: 999px;
      color: var(--green-dark);
      background: var(--lime);
      font-size: 0.9rem;
      font-weight: 800;
      transition: transform 160ms ease, background 160ms ease;
    }
    .hero-cta:hover { transform: translateY(-2px); background: #e5f5ba; }
    .hero-art { position: relative; min-height: 290px; }
    .hero-orbit {
      position: absolute;
      top: 50%;
      left: 52%;
      width: min(29vw, 350px);
      aspect-ratio: 1;
      border: 1px solid rgba(239, 246, 223, 0.25);
      border-radius: 50%;
      transform: translate(-50%, -50%);
    }
    .hero-orbit::before, .hero-orbit::after {
      position: absolute;
      inset: 12%;
      border: 1px solid rgba(239, 246, 223, 0.16);
      border-radius: 50%;
      content: "";
    }
    .hero-orbit::after { inset: 24%; }
    .hero-product {
      position: absolute;
      z-index: 1;
      width: clamp(150px, 18vw, 250px);
      overflow: hidden;
      border: 8px solid rgba(255,255,255,0.14);
      border-radius: 28px;
      background: #f4eadc;
      box-shadow: 0 24px 50px rgba(9, 29, 18, 0.25);
    }
    .hero-product img { display: block; width: 100%; aspect-ratio: 1; object-fit: cover; }
    .hero-product-one { top: 3%; left: 10%; transform: rotate(-9deg); }
    .hero-product-two { right: 3%; bottom: 1%; transform: rotate(9deg); }
    .hero-product-two img { background: #e1e8f4; }
    .hero-spark {
      position: absolute;
      top: 10%;
      right: 12%;
      width: 13px;
      height: 13px;
      border-radius: 50%;
      background: var(--lime);
      box-shadow: 0 0 26px 8px rgba(215, 237, 155, 0.22);
    }

    .catalog { padding: 66px 0 90px; }
    .catalog-heading {
      display: flex;
      align-items: end;
      justify-content: space-between;
      gap: 24px;
      margin-bottom: 25px;
    }
    .section-kicker { margin: 0 0 8px; color: #718174; font-size: 0.76rem; font-weight: 750; letter-spacing: 0.14em; text-transform: uppercase; }
    .catalog-heading h2 { margin: 0; font-size: clamp(1.9rem, 3vw, 2.7rem); letter-spacing: -0.065em; }
    .result-count { margin: 0 0 5px; color: var(--muted); font-size: 0.9rem; }
    .category-list { display: flex; gap: 10px; overflow-x: auto; margin: 0 0 26px; padding: 2px 1px 5px; scrollbar-width: thin; }
    .category-chip {
      flex: 0 0 auto;
      padding: 10px 16px;
      border: 1px solid #e1e3dc;
      border-radius: 999px;
      color: #59665c;
      background: transparent;
      font-size: 0.82rem;
      font-weight: 700;
      transition: color 160ms ease, background 160ms ease, border-color 160ms ease;
    }
    .category-chip:hover, .category-chip.active { border-color: var(--green); color: #fff; background: var(--green); }
    .product-grid { display: grid; grid-template-columns: repeat(4, minmax(0, 1fr)); gap: 22px; }
    .product-card {
      min-width: 0;
      overflow: hidden;
      border: 1px solid rgba(25, 35, 31, 0.055);
      border-radius: 20px;
      background: var(--surface);
      box-shadow: 0 8px 26px rgba(27, 45, 34, 0.045);
      transition: transform 200ms ease, box-shadow 200ms ease;
    }
    .product-card:hover { transform: translateY(-5px); box-shadow: var(--shadow); }
    .product-media {
      position: relative;
      overflow: hidden;
      margin: 10px 10px 0;
      border-radius: 14px;
      background: #e8eee8;
    }
    .product-media img {
      display: block;
      width: 100%;
      aspect-ratio: 1.22 / 1;
      object-fit: cover;
      transition: transform 350ms ease;
    }
    .product-card:hover .product-media img { transform: scale(1.045); }
    .product-category {
      position: absolute;
      top: 12px;
      left: 12px;
      padding: 7px 10px;
      border: 1px solid rgba(255,255,255,0.7);
      border-radius: 999px;
      color: #304338;
      background: rgba(255,255,255,0.86);
      font-size: 0.68rem;
      font-weight: 750;
      backdrop-filter: blur(8px);
    }
    .product-info { display: flex; min-height: 190px; flex-direction: column; padding: 17px 18px 18px; }
    .product-brand { margin: 0 0 6px; color: #7d887f; font-size: 0.7rem; font-weight: 750; letter-spacing: 0.1em; text-transform: uppercase; }
    .product-info h3 { margin: 0; font-size: 1.05rem; line-height: 1.35; letter-spacing: -0.025em; }
    .product-description {
      display: -webkit-box;
      overflow: hidden;
      margin: 8px 0 14px;
      color: var(--muted);
      font-size: 0.8rem;
      line-height: 1.5;
      -webkit-box-orient: vertical;
      -webkit-line-clamp: 2;
    }
    .product-bottom { display: flex; align-items: center; justify-content: space-between; gap: 12px; margin-top: auto; }
    .price { color: var(--ink); font-size: 1.13rem; font-weight: 800; letter-spacing: -0.045em; white-space: nowrap; }
    .add-button {
      display: inline-flex;
      min-height: 42px;
      align-items: center;
      justify-content: center;
      gap: 7px;
      padding: 0 14px;
      border: 0;
      border-radius: 11px;
      color: #fff;
      background: var(--green);
      font-size: 0.76rem;
      font-weight: 750;
      cursor: pointer;
      transition: background 160ms ease, transform 160ms ease;
    }
    .add-button:hover { transform: translateY(-1px); background: var(--green-dark); }
    .empty-state { padding: 52px 24px; border: 1px dashed #cfd7ca; border-radius: 18px; color: var(--muted); text-align: center; }
    .site-footer { padding: 24px 0; border-top: 1px solid var(--line); color: #78827a; font-size: 0.8rem; }
    .footer-inner { display: flex; justify-content: space-between; gap: 20px; }

    @media (max-width: 1150px) {
      .nav-shell { grid-template-columns: auto minmax(190px, 1fr) auto; gap: 24px; }
      .product-grid { grid-template-columns: repeat(3, minmax(0, 1fr)); }
      .hero { min-height: 370px; }
    }
    @media (max-width: 820px) {
      .page-width { width: min(100% - 40px, 1560px); }
      .nav-shell { min-height: 74px; grid-template-columns: auto 1fr; gap: 14px 20px; padding-block: 12px; }
      .search-form { grid-row: 2; grid-column: 1 / -1; width: 100%; }
      .nav-links { justify-self: end; gap: 18px; }
      .hero { min-height: 350px; grid-template-columns: 1.1fr 0.9fr; padding: 42px; }
      .hero-art { min-height: 245px; }
      .hero-product { width: clamp(130px, 21vw, 200px); }
      .product-grid { grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 16px; }
    }
    @media (max-width: 560px) {
      .page-width { width: min(100% - 28px, 1560px); }
      .nav-shell { gap: 12px; }
      .brand { font-size: 1.05rem; }
      .brand-mark { width: 34px; height: 34px; }
      .nav-links { gap: 12px; }
      .nav-links > a { font-size: 0.8rem; }
      .nav-links .admin-link { display: none; }
      .hero { min-height: unset; grid-template-columns: 1fr; gap: 10px; margin-top: 16px; padding: 32px 25px 20px; border-radius: 22px; }
      .hero h1 { font-size: clamp(2.6rem, 12vw, 4rem); }
      .hero-copy > p { margin: 16px 0 22px; font-size: 0.9rem; }
      .hero-art { min-height: 215px; }
      .hero-orbit { width: 205px; }
      .hero-product { width: 155px; border-width: 6px; border-radius: 20px; }
      .hero-product-one { top: 4%; left: 7%; }
      .hero-product-two { right: 5%; bottom: 2%; }
      .catalog { padding: 42px 0 60px; }
      .catalog-heading { align-items: start; flex-direction: column; gap: 8px; margin-bottom: 18px; }
      .product-grid { grid-template-columns: 1fr; gap: 14px; }
      .product-card { display: grid; grid-template-columns: minmax(110px, 0.8fr) 1.2fr; align-items: stretch; }
      .product-media { align-self: stretch; margin: 8px; }
      .product-media img { height: 100%; min-height: 170px; aspect-ratio: auto; }
      .product-category { top: 8px; left: 8px; padding: 5px 7px; font-size: 0.59rem; }
      .product-info { min-height: 0; padding: 14px 12px 14px 4px; }
      .product-info h3 { font-size: 0.95rem; }
      .product-description { margin: 6px 0 10px; font-size: 0.74rem; }
      .product-bottom { align-items: start; flex-direction: column; gap: 10px; }
      .add-button { width: 100%; }
      .footer-inner { flex-direction: column; gap: 6px; }
    }
    @media (prefers-reduced-motion: reduce) {
      *, *::before, *::after { scroll-behavior: auto !important; transition-duration: 0.01ms !important; }
    }
  </style>
  <link rel="stylesheet" href="assets/store.css" />
</head>
<body>
  <header class="site-header">
    <div class="nav-shell page-width">
      <a class="brand" href="index.php" aria-label="ShopCatalog home">
        <span class="brand-mark" aria-hidden="true">
          <svg width="21" height="21" viewBox="0 0 24 24" fill="none">
            <path d="M4 8.5h16l-1.2 11H5.2L4 8.5Z" stroke="currentColor" stroke-width="1.8" stroke-linejoin="round"/>
            <path d="M8.5 9V6a3.5 3.5 0 0 1 7 0v3" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"/>
          </svg>
        </span>
        <span>shopcatalog</span>
      </a>
      <form class="search-form" method="GET" action="index.php" role="search">
        <input type="search" name="q" maxlength="100" value="<?= e($query) ?>" placeholder="Search products, brands and more" aria-label="Search products and brands" />
        <?php if ($category !== ''): ?><input type="hidden" name="category" value="<?= e($category) ?>" /><?php endif; ?>
        <button type="submit" aria-label="Search">
          <svg width="17" height="17" viewBox="0 0 24 24" fill="none" aria-hidden="true">
            <circle cx="10.8" cy="10.8" r="6.8" stroke="currentColor" stroke-width="2"/>
            <path d="m16 16 4.2 4.2" stroke="currentColor" stroke-width="2" stroke-linecap="round"/>
          </svg>
        </button>
      </form>
      <nav class="nav-links" aria-label="Main navigation">
        <a href="index.php#products">Products</a>
        <a class="cart-link" href="cart.php">
          <svg width="18" height="18" viewBox="0 0 24 24" fill="none" aria-hidden="true">
            <path d="M3 4h2l2.2 11.1a2 2 0 0 0 2 1.6h8.4a2 2 0 0 0 1.9-1.4L21 8H6" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"/>
            <circle cx="10" cy="20" r="1.2" fill="currentColor"/><circle cx="18" cy="20" r="1.2" fill="currentColor"/>
          </svg>
          View Cart <span class="cart-count"><?= (int) $cartCount ?></span>
        </a>
        <a class="admin-link" href="admin/add_product.php">Admin</a>
      </nav>
    </div>
  </header>

  <main class="page-width">
    <section class="hero" aria-labelledby="hero-title">
      <div class="hero-copy">
        <div class="eyebrow">The everyday edit</div>
        <h1 id="hero-title">A little more <span>good</span> in every day.</h1>
        <p>Thoughtful finds for your routine, your next adventure, and all the moments in between.</p>
        <a class="hero-cta" href="#products">
          Shop the Collection
          <svg width="18" height="18" viewBox="0 0 24 24" fill="none" aria-hidden="true">
            <path d="M5 12h14m-6-6 6 6-6 6" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/>
          </svg>
        </a>
      </div>
      <div class="hero-art" aria-hidden="true">
        <div class="hero-orbit"></div>
        <span class="hero-spark"></span>
        <div class="hero-product hero-product-one"><img src="assets/headphones.svg" alt="" /></div>
        <div class="hero-product hero-product-two"><img src="assets/sneakers.svg" alt="" /></div>
      </div>
    </section>

    <section class="catalog" id="products" aria-labelledby="products-heading">
      <div class="catalog-heading">
        <div>
          <p class="section-kicker">Made for your everyday</p>
          <h2 id="products-heading">Find your next favorite</h2>
        </div>
        <p class="result-count"><?= count($products) ?> <?= count($products) === 1 ? 'item' : 'items' ?> to explore</p>
      </div>
      <nav class="category-list" aria-label="Filter products by category">
        <?php
        $allParameters = [];
        if ($query !== '') {
            $allParameters['q'] = $query;
        }
        $allHref = 'index.php' . ($allParameters ? '?' . http_build_query($allParameters) : '') . '#products';
        ?>
        <a class="category-chip <?= $category === '' ? 'active' : '' ?>" href="<?= e($allHref) ?>" <?= $category === '' ? 'aria-current="true"' : '' ?>>Everything</a>
        <?php foreach ($categories as $option): ?>
          <?php
          $categoryParameters = $allParameters;
          $categoryParameters['category'] = $option;
          $categoryHref = 'index.php?' . http_build_query($categoryParameters) . '#products';
          ?>
          <a class="category-chip <?= $category === $option ? 'active' : '' ?>" href="<?= e($categoryHref) ?>" <?= $category === $option ? 'aria-current="true"' : '' ?>><?= e($option) ?></a>
        <?php endforeach; ?>
      </nav>

      <?php if (!$products): ?>
        <div class="empty-state">No products match your search yet. Try another keyword or category.</div>
      <?php else: ?>
        <div class="product-grid">
          <?php foreach ($products as $product): ?>
            <?php
            $imagePath = (string) ($product['image'] ?? '');
            if (
                !preg_match('#^assets/[A-Za-z0-9_-]+(?:/[A-Za-z0-9_-]+)*\.(?:png|jpe?g|webp|gif)$#iD', $imagePath)
                || !is_file(__DIR__ . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $imagePath))
            ) {
                $imagePath = $categoryImages[$product['category']] ?? 'assets/headphones.svg';
            }
            ?>
            <article class="product-card">
              <div class="product-media">
                <img src="<?= e($imagePath) ?>" alt="<?= e($product['title']) ?>" loading="lazy" />
                <span class="product-category"><?= e($product['category']) ?></span>
              </div>
              <div class="product-info">
                <p class="product-brand"><?= e($product['brand']) ?></p>
                <h3><?= e($product['title']) ?></h3>
                <p class="product-description"><?= e($product['description'] ?? '') ?></p>
                <div class="product-bottom">
                  <div class="price">₹<?= e(format_cents(decimal_to_cents((string) $product['price']))) ?></div>
                  <form method="POST" action="index.php">
                    <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>" />
                    <input type="hidden" name="product_id" value="<?= (int) $product['id'] ?>" />
                    <button class="add-button" type="submit" name="action" value="add_to_cart">
                      <svg width="15" height="15" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                        <path d="M12 5v14m-7-7h14" stroke="currentColor" stroke-width="2" stroke-linecap="round"/>
                      </svg>
                      Add to Cart
                    </button>
                  </form>
                </div>
              </div>
            </article>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>
    </section>
  </main>

  <footer class="site-footer">
    <div class="footer-inner page-width">
      <span>© <?= date('Y') ?> ShopCatalog</span>
      <span>Good things for every day.</span>
    </div>
  </footer>
</body>
</html>
