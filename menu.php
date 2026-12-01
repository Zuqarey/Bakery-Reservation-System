<?php
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');

try {
    require_once __DIR__ . '/db.php';

    if (!isset($conn) || !($conn instanceof mysqli)) {
        throw new RuntimeException('db.php did not create a mysqli connection.');
    }

    // Check actual table columns so the menu works with either product.sql
    // or the earlier product table schema.
    $columns = [];
    $columnResult = $conn->query("SHOW COLUMNS FROM `product`");
    while ($column = $columnResult->fetch_assoc()) {
        $columns[$column['Field']] = true;
    }

    $required = ['product_name', 'price', 'category', 'image_path'];
    foreach ($required as $field) {
        if (!isset($columns[$field])) {
            throw new RuntimeException("Missing required product column: " . $field);
        }
    }

    $select = [
        '`product_name`',
        '`price`',
        '`category`',
        '`image_path`',
        isset($columns['description']) ? '`description`' : "'' AS `description`",
        isset($columns['available_branch']) ? '`available_branch`' : "'All' AS `available_branch`"
    ];

    $where = [];
    if (isset($columns['is_active'])) {
        $where[] = '`is_active` = 1';
    }
    if (isset($columns['product_quantity'])) {
        $where[] = '`product_quantity` >= 0';
    }

    $sql = 'SELECT ' . implode(', ', $select) . ' FROM `product`';
    if ($where) {
        $sql .= ' WHERE ' . implode(' AND ', $where);
    }
    $sql .= isset($columns['product_id']) ? ' ORDER BY `product_id` ASC' : ' ORDER BY `product_name` ASC';

    $result = $conn->query($sql);
    $products = [];

    while ($row = $result->fetch_assoc()) {
        $products[] = [
            $row['product_name'],
            (float)$row['price'],
            $row['category'],
            $row['image_path'],
            $row['description'],
            $row['available_branch'] ?: 'All'
        ];
    }

    echo json_encode($products, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
} catch (Throwable $e) {
    error_log('Menu API error: ' . $e->getMessage());
    http_response_code(500);
    // localhost troubleshooting: include the exact cause in the response
    echo json_encode([
        'error' => 'Menu API failed',
        'detail' => $e->getMessage()
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
}
?>
