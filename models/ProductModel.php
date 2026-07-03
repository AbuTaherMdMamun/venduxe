<?php
declare(strict_types=1);

/**
 * ProductModel.php — Venduxe
 *
 * Handles all database operations for:
 *   - products         (listing, detail, CRUD, image path, status)
 *   - product_variants (listing per product, CRUD, stock management)
 *   - categories       (listing, CRUD — Admin)
 *
 * Every query uses mysqli prepared statements.
 */
class ProductModel
{
    private mysqli $conn;

    public function __construct(mysqli $conn)
    {
        $this->conn = $conn;
    }

    // =========================================================================
    // CATEGORIES
    // =========================================================================

    /**
     * Return all categories ordered alphabetically.
     *
     * @return array[]
     */
    public function getAllCategories(): array
    {
        $stmt = $this->conn->prepare(
            'SELECT id, name, slug, gender
             FROM categories
             ORDER BY name ASC'
        );
        $stmt->execute();
        $result = $stmt->get_result();
        $rows   = $result->fetch_all(MYSQLI_ASSOC);
        $stmt->close();

        return $rows;
    }

    /**
     * Find one category by its slug.
     *
     * @return array|null
     */
    public function getCategoryBySlug(string $slug): ?array
    {
        $stmt = $this->conn->prepare(
            'SELECT id, name, slug, gender
             FROM categories
             WHERE slug = ?
             LIMIT 1'
        );
        $stmt->bind_param('s', $slug);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        return $row ?: null;
    }

    /**
     * Find one category by its ID.
     *
     * @return array|null
     */
    public function getCategoryById(int $id): ?array
    {
        $stmt = $this->conn->prepare(
            'SELECT id, name, slug, gender FROM categories WHERE id = ? LIMIT 1'
        );
        $stmt->bind_param('i', $id);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        return $row ?: null;
    }

    /**
     * Create a new category. Admin only.
     *
     * @return int|false  New category ID or false on failure.
     */
    public function createCategory(string $name, string $slug, string $gender): int|false
    {
        $stmt = $this->conn->prepare(
            'INSERT INTO categories (name, slug, gender) VALUES (?, ?, ?)'
        );
        $stmt->bind_param('sss', $name, $slug, $gender);

        if (!$stmt->execute()) {
            $stmt->close();
            return false;
        }

        $id = (int) $this->conn->insert_id;
        $stmt->close();
        return $id;
    }

    /**
     * Update an existing category. Admin only.
     */
    public function updateCategory(int $id, string $name, string $slug, string $gender): bool
    {
        $stmt = $this->conn->prepare(
            'UPDATE categories SET name = ?, slug = ?, gender = ? WHERE id = ?'
        );
        $stmt->bind_param('sssi', $name, $slug, $gender, $id);
        $ok = $stmt->execute();
        $stmt->close();

        return $ok;
    }

    /**
     * Delete a category. Products in this category will have category_id set
     * to NULL (ON DELETE SET NULL is defined in the schema).
     */
    public function deleteCategory(int $id): bool
    {
        $stmt = $this->conn->prepare('DELETE FROM categories WHERE id = ?');
        $stmt->bind_param('i', $id);
        $ok = $stmt->execute();
        $stmt->close();

        return $ok;
    }

    // =========================================================================
    // PRODUCTS — PUBLIC / CUSTOMER FACING
    // =========================================================================

    /**
     * Fetch all published products with their category name.
     * Optional filter by category ID or gender (from category).
     *
     * @return array[]
     */
    public function getPublishedProducts(?int $categoryId = null, ?string $gender = null): array
    {
        $sql = 'SELECT p.id, p.title, p.description, p.price,
                       p.featured_image_path, p.status, p.created_at,
                       c.name AS category_name, c.slug AS category_slug, c.gender
                FROM   products p
                LEFT JOIN categories c ON p.category_id = c.id
                WHERE  p.status = \'published\'';

        $params = [];
        $types  = '';

        if ($categoryId !== null) {
            $sql    .= ' AND p.category_id = ?';
            $types  .= 'i';
            $params[] = $categoryId;
        }

        if ($gender !== null) {
            $sql    .= ' AND c.gender = ?';
            $types  .= 's';
            $params[] = $gender;
        }

        $sql .= ' ORDER BY p.created_at DESC';

        $stmt = $this->conn->prepare($sql);

        if (!empty($params)) {
            $stmt->bind_param($types, ...$params);
        }

        $stmt->execute();
        $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();

        return $rows;
    }

    /**
     * Fetch a single published product by ID with its category.
     *
     * @return array|null
     */
    public function getPublishedProductById(int $id): ?array
    {
        $stmt = $this->conn->prepare(
            'SELECT p.id, p.title, p.description, p.price,
                    p.featured_image_path, p.status, p.created_at,
                    c.name AS category_name, c.slug AS category_slug, c.gender
             FROM   products p
             LEFT JOIN categories c ON p.category_id = c.id
             WHERE  p.id = ?
               AND  p.status = \'published\'
             LIMIT 1'
        );
        $stmt->bind_param('i', $id);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        return $row ?: null;
    }

    // =========================================================================
    // PRODUCTS — STOCK MANAGER / ADMIN (ALL STATUSES)
    // =========================================================================

    /**
     * Fetch all products regardless of status. For dashboard views.
     *
     * @return array[]
     */
    public function getAllProducts(): array
    {
        $stmt = $this->conn->prepare(
            'SELECT p.id, p.title, p.price, p.status, p.featured_image_path,
                    p.created_at, c.name AS category_name
             FROM   products p
             LEFT JOIN categories c ON p.category_id = c.id
             ORDER BY p.created_at DESC'
        );
        $stmt->execute();
        $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();

        return $rows;
    }

    /**
     * Fetch a single product by ID (any status). For edit forms.
     *
     * @return array|null
     */
    public function getProductById(int $id): ?array
    {
        $stmt = $this->conn->prepare(
            'SELECT p.id, p.category_id, p.title, p.description, p.price,
                    p.featured_image_path, p.status, p.created_at,
                    c.name AS category_name, c.gender
             FROM   products p
             LEFT JOIN categories c ON p.category_id = c.id
             WHERE  p.id = ?
             LIMIT 1'
        );
        $stmt->bind_param('i', $id);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        return $row ?: null;
    }

    /**
     * Create a new product. Returns new product ID or false.
     *
     * @return int|false
     */
    public function createProduct(
        ?int   $categoryId,
        string $title,
        string $description,
        float  $price,
        ?string $imagePath = null,
        string  $status    = 'draft'
    ): int|false {
        $stmt = $this->conn->prepare(
            'INSERT INTO products
                (category_id, title, description, price, featured_image_path, status)
             VALUES (?, ?, ?, ?, ?, ?)'
        );

        // category_id can be NULL — use 'i' but bind by reference
        $stmt->bind_param('issdss', $categoryId, $title, $description, $price, $imagePath, $status);

        if (!$stmt->execute()) {
            $stmt->close();
            return false;
        }

        $newId = (int) $this->conn->insert_id;
        $stmt->close();
        return $newId;
    }

    /**
     * Update an existing product's core fields.
     */
    public function updateProduct(
        int    $id,
        ?int   $categoryId,
        string $title,
        string $description,
        float  $price,
        string $status
    ): bool {
        $stmt = $this->conn->prepare(
            'UPDATE products
             SET category_id = ?, title = ?, description = ?, price = ?, status = ?
             WHERE id = ?'
        );
        $stmt->bind_param('issdsi', $categoryId, $title, $description, $price, $status, $id);
        $ok = $stmt->execute();
        $stmt->close();

        return $ok;
    }

    /**
     * Update only the featured image path for a product.
     * Called separately after a successful file upload.
     */
    public function updateFeaturedImage(int $productId, string $imagePath): bool
    {
        $stmt = $this->conn->prepare(
            'UPDATE products SET featured_image_path = ? WHERE id = ?'
        );
        $stmt->bind_param('si', $imagePath, $productId);
        $ok = $stmt->execute();
        $stmt->close();

        return $ok;
    }

    /**
     * Delete a product. Cascades to variants, cart_items, wishlists.
     */
    public function deleteProduct(int $id): bool
    {
        $stmt = $this->conn->prepare('DELETE FROM products WHERE id = ?');
        $stmt->bind_param('i', $id);
        $ok = $stmt->execute();
        $stmt->close();

        return $ok;
    }

    /**
     * Count all products (for admin stat cards).
     */
    public function countAll(): int
    {
        $result = $this->conn->query('SELECT COUNT(*) FROM products');
        return (int) $result->fetch_row()[0];
    }

    /**
     * Count published products.
     */
    public function countPublished(): int
    {
        $result = $this->conn->query("SELECT COUNT(*) FROM products WHERE status = 'published'");
        return (int) $result->fetch_row()[0];
    }

    // =========================================================================
    // PRODUCT VARIANTS
    // =========================================================================

    /**
     * Fetch all variants for a given product, ordered by size then color.
     *
     * @return array[]
     */
    public function getVariantsByProductId(int $productId): array
    {
        $stmt = $this->conn->prepare(
            'SELECT id, product_id, size, color, sku, stock_quantity
             FROM   product_variants
             WHERE  product_id = ?
             ORDER BY FIELD(size, \'XS\', \'S\', \'M\', \'L\', \'XL\', \'XXL\'), color ASC'
        );
        $stmt->bind_param('i', $productId);
        $stmt->execute();
        $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();

        return $rows;
    }

    /**
     * Fetch a single variant by its ID.
     *
     * @return array|null
     */
    public function getVariantById(int $variantId): ?array
    {
        $stmt = $this->conn->prepare(
            'SELECT pv.id, pv.product_id, pv.size, pv.color, pv.sku,
                    pv.stock_quantity, p.title AS product_title, p.price,
                    p.featured_image_path
             FROM   product_variants pv
             JOIN   products p ON pv.product_id = p.id
             WHERE  pv.id = ?
             LIMIT 1'
        );
        $stmt->bind_param('i', $variantId);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        return $row ?: null;
    }

    /**
     * Fetch a variant by SKU (useful for import / duplicate checks).
     *
     * @return array|null
     */
    public function getVariantBySku(string $sku): ?array
    {
        $stmt = $this->conn->prepare(
            'SELECT id, product_id, size, color, sku, stock_quantity
             FROM   product_variants
             WHERE  sku = ?
             LIMIT 1'
        );
        $stmt->bind_param('s', $sku);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        return $row ?: null;
    }

    /**
     * Create a new product variant.
     *
     * @return int|false  New variant ID or false on failure.
     */
    public function createVariant(
        int    $productId,
        string $size,
        string $color,
        string $sku,
        int    $stockQuantity
    ): int|false {
        $stmt = $this->conn->prepare(
            'INSERT INTO product_variants (product_id, size, color, sku, stock_quantity)
             VALUES (?, ?, ?, ?, ?)'
        );
        $stmt->bind_param('isssi', $productId, $size, $color, $sku, $stockQuantity);

        if (!$stmt->execute()) {
            $stmt->close();
            return false;
        }

        $newId = (int) $this->conn->insert_id;
        $stmt->close();
        return $newId;
    }

    /**
     * Update an existing variant's details.
     */
    public function updateVariant(
        int    $variantId,
        string $size,
        string $color,
        string $sku,
        int    $stockQuantity
    ): bool {
        $stmt = $this->conn->prepare(
            'UPDATE product_variants
             SET size = ?, color = ?, sku = ?, stock_quantity = ?
             WHERE id = ?'
        );
        $stmt->bind_param('sssii', $size, $color, $sku, $stockQuantity, $variantId);
        $ok = $stmt->execute();
        $stmt->close();

        return $ok;
    }

    /**
     * Adjust stock quantity by a delta (positive = restock, negative = deduct).
     * Ensures quantity never goes below 0.
     */
    public function adjustStock(int $variantId, int $delta): bool
    {
        $stmt = $this->conn->prepare(
            'UPDATE product_variants
             SET stock_quantity = GREATEST(0, stock_quantity + ?)
             WHERE id = ?'
        );
        $stmt->bind_param('ii', $delta, $variantId);
        $ok = $stmt->execute();
        $stmt->close();

        return $ok;
    }

    /**
     * Delete a product variant.
     * Will fail (foreign key constraint) if it exists in order_items.
     */
    public function deleteVariant(int $variantId): bool
    {
        $stmt = $this->conn->prepare('DELETE FROM product_variants WHERE id = ?');
        $stmt->bind_param('i', $variantId);
        $ok = $stmt->execute();
        $stmt->close();

        return $ok;
    }

    /**
     * Fetch all variants with their parent product info — for the
     * Stock Manager's full inventory view.
     *
     * @return array[]
     */
    public function getAllVariantsWithProduct(): array
    {
        $stmt = $this->conn->prepare(
            'SELECT pv.id AS variant_id, pv.size, pv.color, pv.sku,
                    pv.stock_quantity, p.id AS product_id, p.title,
                    p.price, p.status
             FROM   product_variants pv
             JOIN   products p ON pv.product_id = p.id
             ORDER BY p.title ASC,
                      FIELD(pv.size, \'XS\', \'S\', \'M\', \'L\', \'XL\', \'XXL\'),
                      pv.color ASC'
        );
        $stmt->execute();
        $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();

        return $rows;
    }

    /**
     * Count total SKUs in the system.
     */
    public function countVariants(): int
    {
        $result = $this->conn->query('SELECT COUNT(*) FROM product_variants');
        return (int) $result->fetch_row()[0];
    }

    /**
     * Count variants with stock_quantity = 0 (out of stock).
     */
    public function countOutOfStock(): int
    {
        $result = $this->conn->query('SELECT COUNT(*) FROM product_variants WHERE stock_quantity = 0');
        return (int) $result->fetch_row()[0];
    }
}
