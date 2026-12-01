-- phpMyAdmin SQL Dump
-- version 5.2.1
-- https://www.phpmyadmin.net/
--
-- Host: 127.0.0.1:3306
-- Generation Time: Nov 23, 2026 at 06:02 PM
-- Server version: 10.4.32-MariaDB
-- PHP Version: 8.2.12

SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
START TRANSACTION;
SET time_zone = "+00:00";


/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!40101 SET NAMES utf8mb4 */;

--
-- Database: `bakery_reservation_system`
--

-- --------------------------------------------------------

--
-- Table structure for table `product`
--

CREATE TABLE `product` (
  `product_id` int(11) NOT NULL,
  `product_name` varchar(150) NOT NULL,
  `price` decimal(10,2) NOT NULL DEFAULT 0.00,
  `product_quantity` int(11) NOT NULL DEFAULT 0,
  `category` varchar(50) NOT NULL DEFAULT 'Cakes',
  `description` text DEFAULT NULL,
  `image_path` varchar(255) DEFAULT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  `order_id` int(11) DEFAULT NULL,
  `available_branch` varchar(20) NOT NULL DEFAULT 'All'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `product`
--

INSERT INTO `product` (`product_id`, `product_name`, `price`, `product_quantity`, `category`, `description`, `image_path`, `is_active`, `order_id`, `available_branch`) VALUES
(1, 'Strawberry Cloud Cake', 85.00, 41, 'Cakes', 'Strawberry cake', 'strawberrycloudcake.jpg', 1, NULL, 'All'),
(2, 'Morning Croissant', 8.00, 39, 'Best Seller', 'Buttery croissant', 'morningcroissant.jpg', 1, NULL, 'All'),
(3, 'Macaron', 5.00, 47, 'Pastries', 'French macaron', 'macaron.jpg', 1, NULL, 'All'),
(4, 'Creampuff Strawberry', 7.00, 49, 'Pastries', 'Strawberry cream puff', 'creampuff.jpg', 1, NULL, 'All'),
(5, 'Strawberry Cheese Cake', 90.00, 45, 'Cakes', 'Strawberry cheesecake', 'strawberrycheesecake.jpg', 1, NULL, 'All'),
(6, 'Cheesy Kunafa Pistachio', 12.00, 48, 'Special', 'Only Available in Branches Penang', 'kunafa.jpg', 1, NULL, 'Penang'),
(7, 'Chocolate Chip Cookies', 6.00, 50, 'Cookies', 'Chocolate chip cookies', 'chocolatechip.jpg', 1, NULL, 'All'),
(8, 'Redvelvet Cookies', 6.00, 50, 'Cookies', 'Red velvet cookies', 'redvelvet.jpg', 1, NULL, 'All'),
(9, 'Dark Chocolate Cookies', 6.00, 50, 'Cookies', 'Dark chocolate cookies', 'darkchocolate.jpg', 1, NULL, 'All'),
(10, 'Blueberry Cookies', 6.00, 50, 'Cookies', 'Blueberry cookies', 'blueberry.jpg', 1, NULL, 'All'),
(11, 'Harumanis Mango Cake', 95.00, 50, 'Special', 'Only Available in Branches Perlis', 'harumaniscake.jpg', 1, NULL, 'Perlis'),
(12, 'Harumanis Cream Puff', 8.00, 49, 'Pastries', 'Mango cream puff', 'harumanisc.jpg', 1, NULL, 'All'),
(13, 'Kaya Butter Croissant', 9.00, 50, 'Pastries', 'Kaya croissant', 'kayacroissant.jpg', 1, NULL, 'All'),
(14, 'Gula Melaka Cheesecake', 90.00, 50, 'Cakes', 'Gula Melaka cheesecake', 'pandancake.jpg', 1, NULL, 'All'),
(15, 'Pandan Coconut Cookies', 6.00, 48, 'Cookies', 'Pandan cookies', 'onde.jpg', 1, NULL, 'All'),
(16, 'Dragon Cake', 100.00, 50, 'Special', 'Only Available in Branches Kedah', 'dragon.jpg', 1, NULL, 'Kedah'),
(17, 'Durian Cake', 100.00, 50, 'Special', 'Only Available in Branches Kedah', 'duriancake.jpg', 1, NULL, 'Kedah'),
(19, 'Salted Caramel Brownies', 8.00, 50, 'Best Seller', 'Caramel brownies', 'caramel.jpg', 1, NULL, 'All'),
(20, 'Lemon Blueberry Cake', 90.00, 50, 'Cakes', 'Lemon blueberry cake', 'lemonblueberry.jpg', 1, NULL, 'All'),
(22, 'Fresh Fruit Cake', 89.90, 10, 'Cakes', 'Cakes with fresh fruit', 'images/fruitcake.jpg', 1, NULL, 'All'),
(23, 'Biscoff Cheesecake', 79.90, 9, 'Special', 'Only Available in Branches Penang', 'images/biscofcake.jpg', 1, NULL, 'Penang'),
(24, 'Matcha Chocolate Cookies', 7.50, 20, 'Cookies', 'Cookies with flavour matcha', 'images/cookiesmatcha.jpg', 1, NULL, 'All'),
(25, 'Dubai Chewy Cookie', 8.90, 22, 'Best Seller', 'A chewy cookie with kunafa inside', 'images/cuwikuki.jpg', 1, NULL, 'All');

--
-- Indexes for dumped tables
--

--
-- Indexes for table `product`
--
ALTER TABLE `product`
  ADD PRIMARY KEY (`product_id`),
  ADD UNIQUE KEY `product_name` (`product_name`);

--
-- AUTO_INCREMENT for dumped tables
--

--
-- AUTO_INCREMENT for table `product`
--
ALTER TABLE `product`
  MODIFY `product_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=26;
COMMIT;

/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
