-- phpMyAdmin SQL Dump
-- version 5.2.1
-- https://www.phpmyadmin.net/
--
-- Host: 127.0.0.1
-- Generation Time: Nov 20, 2025 at 09:45 AM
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
-- Database: `realestatedb`
--

DELIMITER $$
--
-- Procedures
--
CREATE DEFINER=`root`@`localhost` PROCEDURE `AcceptOfferAndTransact` (IN `offerId` INT, IN `finalPrice` DECIMAL(15,2), OUT `transactionStatus` VARCHAR(100))   BEGIN
    DECLARE propId INT;

    
    START TRANSACTION;

    
    SELECT prop_id INTO propId FROM Offer WHERE offer_id = offerId;

    
    UPDATE Offer
    SET status = 'Accepted'
    WHERE offer_id = offerId;

    
    INSERT INTO Transaction (offer_id, final_price, date, status)
    VALUES (offerId, finalPrice, CURDATE(), 'In Escrow');

    
    UPDATE Property
    SET status = 'Pending'
    WHERE prop_id = propId;

    
    COMMIT;
    SET transactionStatus = 'Success: Offer accepted and transaction recorded.';

END$$

DELIMITER ;

-- --------------------------------------------------------

--
-- Stand-in structure for view `active_listings`
-- (See below for the actual view)
--
CREATE TABLE `active_listings` (
`prop_id` int(11)
,`address` varchar(255)
,`type` enum('House','Apartment','Condo','Villa','Land')
,`bedrooms` int(11)
,`price` decimal(15,2)
,`listing_date` date
,`agent_name` varchar(100)
,`agent_contact` varchar(255)
);

-- --------------------------------------------------------

--
-- Table structure for table `admin`
--

CREATE TABLE `admin` (
  `admin_id` int(11) NOT NULL,
  `username` varchar(50) NOT NULL,
  `password` varchar(255) NOT NULL,
  `name` varchar(100) NOT NULL,
  `email` varchar(255) NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `admin`
--

INSERT INTO `admin` (`admin_id`, `username`, `password`, `name`, `email`, `created_at`) VALUES
(1, 'admin', 'admin123', 'System Administrator', 'admin@realestate.com', '2025-11-17 12:49:59');

-- --------------------------------------------------------

--
-- Table structure for table `agent`
--

CREATE TABLE `agent` (
  `agent_id` int(11) NOT NULL,
  `name` varchar(100) NOT NULL,
  `email` varchar(100) DEFAULT NULL,
  `phone` varchar(20) DEFAULT NULL,
  `license_number` varchar(50) DEFAULT NULL,
  `experience` int(11) DEFAULT NULL,
  `specialization` varchar(50) DEFAULT NULL,
  `photo` varchar(255) DEFAULT NULL,
  `created_date` datetime DEFAULT current_timestamp(),
  `license_no` varchar(50) NOT NULL,
  `contact` varchar(255) DEFAULT NULL,
  `password` varchar(255) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `agent`
--

INSERT INTO `agent` (`agent_id`, `name`, `email`, `phone`, `license_number`, `experience`, `specialization`, `photo`, `created_date`, `license_no`, `contact`, `password`) VALUES
(1, 'Sarah Johnson', 'sarah.johnson@realestate.com', '1', 'LIC000001', 3, 'Commercial', NULL, '2025-11-19 22:35:02', 'L1001', 'sarah@mail.com, 555-1001', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi'),
(2, 'John Smith', 'john.smith@realestate.com', '1', 'LIC000002', 20, 'Residential', NULL, '2025-11-19 22:35:02', 'L1002', 'john@mail.com, 555-1002', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi');

-- --------------------------------------------------------

--
-- Table structure for table `appointments`
--

CREATE TABLE `appointments` (
  `appointment_id` int(11) NOT NULL,
  `property_id` int(11) NOT NULL,
  `client_id` int(11) NOT NULL,
  `agent_id` int(11) NOT NULL,
  `appointment_time` datetime NOT NULL,
  `status` enum('Scheduled','Completed','Cancelled') NOT NULL DEFAULT 'Scheduled'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `appointments`
--

INSERT INTO `appointments` (`appointment_id`, `property_id`, `client_id`, `agent_id`, `appointment_time`, `status`) VALUES
(1, 1, 4, 2, '2025-11-20 14:00:00', 'Scheduled'),
(2, 2, 5, 2, '2025-11-19 10:30:00', 'Completed'),
(3, 3, 6, 3, '2025-11-21 11:00:00', 'Scheduled'),
(4, 4, 4, 3, '2025-11-18 15:30:00', 'Completed'),
(5, 5, 6, 2, '2025-11-22 13:00:00', 'Scheduled'),
(6, 6, 3, 2, '2025-11-23 09:00:00', 'Scheduled'),
(7, 7, 5, 3, '2025-11-20 16:00:00', 'Scheduled'),
(8, 8, 4, 2, '2025-11-24 14:30:00', 'Cancelled');

-- --------------------------------------------------------

--
-- Table structure for table `client`
--

CREATE TABLE `client` (
  `client_id` int(11) NOT NULL,
  `name` varchar(100) NOT NULL,
  `email` varchar(100) DEFAULT NULL,
  `phone` varchar(20) DEFAULT NULL,
  `address` text DEFAULT NULL,
  `created_date` datetime DEFAULT current_timestamp(),
  `contact` varchar(255) DEFAULT NULL,
  `password` varchar(255) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `client`
--

INSERT INTO `client` (`client_id`, `name`, `email`, `phone`, `address`, `created_date`, `contact`, `password`) VALUES
(1, 'Alice Brown', 'alice.brown@client.com', '1', 'Address for Alice Brown', '2025-11-19 22:35:02', 'alice@mail.com, 555-2001', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi'),
(2, 'Bob Davis', 'bob.davis@client.com', '1', 'Address for Bob Davis', '2025-11-19 22:35:02', 'bob@mail.com, 555-2002', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi');

-- --------------------------------------------------------

--
-- Table structure for table `clients`
--

CREATE TABLE `clients` (
  `client_id` int(11) NOT NULL,
  `name` varchar(255) NOT NULL,
  `email` varchar(255) NOT NULL,
  `phone` varchar(50) DEFAULT NULL,
  `password` varchar(255) NOT NULL,
  `created_by_agent_id` int(11) NOT NULL,
  `created_at` datetime DEFAULT current_timestamp(),
  `updated_at` datetime DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `clients`
--

INSERT INTO `clients` (`client_id`, `name`, `email`, `phone`, `password`, `created_by_agent_id`, `created_at`, `updated_at`) VALUES
(1, 'mary synthar', 'alice@mail.com', '0778886453', '$2y$10$zHHVrOa5J171Pq4WWZUPKORYxYsFSUwwyUHcwoDkRPkbQhDHJ2Uay', 2, '2025-11-19 16:19:12', '2025-11-19 21:46:11'),
(2, 'ceaser kilma', 'ceaser@mail.com', '0778886453', '$2y$10$BxdZVDwNwwe.gRBIfdM7vuj3Fhl5OWIvMADL.HVPFePerrA79B6vm', 2, '2025-11-19 16:35:10', '2025-11-19 21:46:11'),
(3, 'David Miller', 'david@client.com', '555-3002', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 3, '2025-11-19 21:46:11', '2025-11-19 21:46:11'),
(4, 'Emma Wilson', 'emma@client.com', '555-3003', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 2, '2025-11-19 21:46:11', '2025-11-19 21:46:11'),
(5, 'Frank Garcia', 'frank@investor.com', '555-3004', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 3, '2025-11-19 21:46:11', '2025-11-19 21:46:11'),
(12, 'safi', 'safi@outlook.com', '3344009000', '$2y$10$Cw3zez39.QcVBnKFlhy6m.ZpZEzKB1dgRLH9FjgRBuF6xxET5W2Nq', 0, '2025-11-20 11:38:47', '2025-11-20 11:38:47');

-- --------------------------------------------------------

--
-- Table structure for table `offer`
--

CREATE TABLE `offer` (
  `offer_id` int(11) NOT NULL,
  `prop_id` int(11) NOT NULL,
  `client_id` int(11) NOT NULL,
  `amount` decimal(15,2) NOT NULL,
  `date` date NOT NULL,
  `status` enum('Pending','Accepted','Rejected') DEFAULT 'Pending'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `offer`
--

INSERT INTO `offer` (`offer_id`, `prop_id`, `client_id`, `amount`, `date`, `status`) VALUES
(1, 1, 1, 340000.00, '2025-11-16', 'Accepted'),
(2, 3, 2, 560000.00, '2025-11-17', 'Accepted');

-- --------------------------------------------------------

--
-- Table structure for table `offers`
--

CREATE TABLE `offers` (
  `offer_id` int(11) NOT NULL,
  `property_id` int(11) NOT NULL,
  `client_id` int(11) NOT NULL,
  `offer_amount` decimal(15,2) NOT NULL,
  `offer_date` timestamp NOT NULL DEFAULT current_timestamp(),
  `status` enum('Pending','Accepted','Rejected','Withdrawn') NOT NULL DEFAULT 'Pending'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `offers`
--

INSERT INTO `offers` (`offer_id`, `property_id`, `client_id`, `offer_amount`, `offer_date`, `status`) VALUES
(1, 1, 4, 435000.00, '2025-11-18 07:30:00', 'Pending'),
(2, 2, 5, 650000.00, '2025-11-17 11:15:00', 'Accepted'),
(3, 3, 6, 525000.00, '2025-11-19 06:45:00', 'Pending'),
(4, 1, 6, 440000.00, '2025-11-19 13:20:00', 'Pending'),
(5, 5, 4, 820000.00, '2025-11-16 08:00:00', 'Rejected'),
(6, 6, 4, 275000.00, '2025-11-15 05:20:00', 'Pending'),
(7, 7, 6, 920000.00, '2025-11-19 14:30:00', 'Accepted'),
(8, 8, 5, 700000.00, '2025-11-18 09:45:00', 'Withdrawn');

-- --------------------------------------------------------

--
-- Table structure for table `properties`
--

CREATE TABLE `properties` (
  `property_id` int(11) NOT NULL,
  `agent_id` int(11) NOT NULL,
  `title` varchar(255) NOT NULL,
  `description` text DEFAULT NULL,
  `price` decimal(15,2) NOT NULL,
  `address` varchar(255) NOT NULL,
  `city` varchar(100) DEFAULT NULL,
  `property_type` varchar(50) NOT NULL,
  `status` enum('For Sale','Pending','Sold','Archived') NOT NULL DEFAULT 'For Sale',
  `bedrooms` int(11) DEFAULT NULL,
  `bathrooms` int(11) DEFAULT NULL,
  `size_sqft` int(11) DEFAULT NULL,
  `image_url` varchar(255) DEFAULT NULL COMMENT 'Main property image'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `properties`
--

INSERT INTO `properties` (`property_id`, `agent_id`, `title`, `description`, `price`, `address`, `city`, `property_type`, `status`, `bedrooms`, `bathrooms`, `size_sqft`, `image_url`) VALUES
(1, 2, 'Luxury Downtown Condo', 'Beautiful luxury condo in the heart of downtown with stunning city views, modern amenities, and secure parking.', 450000.00, '123 Main St, Downtown', 'New York', 'Condo', 'For Sale', 2, 2, 1200, 'https://via.placeholder.com/400x300?text=Luxury+Condo'),
(2, 2, 'Modern Family Home', 'Spacious family home with updated kitchen, large backyard, and excellent school district. Perfect for growing families.', 675000.00, '456 Oak Avenue', 'Chicago', 'House', 'For Sale', 4, 3, 2400, 'https://via.placeholder.com/400x300?text=Family+Home'),
(3, 3, 'Investment Property Duplex', 'Great investment opportunity! Two-unit property with strong rental history and positive cash flow.', 550000.00, '789 Pine Road', 'Miami', 'Multi-Family', 'For Sale', 6, 4, 3200, 'https://via.placeholder.com/400x300?text=Investment+Duplex'),
(4, 3, 'Waterfront Villa', 'Stunning waterfront property with private dock, panoramic views, and luxury finishes throughout.', 1200000.00, '101 Beach Drive', 'Miami', 'Villa', 'Pending', 5, 4, 3800, 'https://via.placeholder.com/400x300?text=Waterfront+Villa'),
(5, 2, 'Commercial Retail Space', 'Prime commercial space in high-traffic area. Ideal for retail business with excellent visibility.', 850000.00, '202 Commerce St', 'Chicago', 'Commercial', 'For Sale', 0, 2, 2500, 'https://via.placeholder.com/400x300?text=Commercial+Space'),
(6, 2, 'Cozy Starter Home', 'Perfect first home with recent updates, energy-efficient features, and move-in ready condition.', 285000.00, '303 Maple Lane', 'Austin', 'House', 'For Sale', 3, 2, 1600, 'https://via.placeholder.com/400x300?text=Starter+Home'),
(7, 3, 'Luxury Penthouse', 'Exclusive penthouse with rooftop terrace, premium finishes, and breathtaking city skyline views.', 950000.00, '404 Sky Tower', 'Miami', 'Condo', 'For Sale', 3, 3, 2200, 'https://via.placeholder.com/400x300?text=Penthouse'),
(8, 2, 'Income Generating Triplex', 'Three-unit property with stable tenants, excellent location near university, and strong rental demand.', 720000.00, '505 College Ave', 'Chicago', 'Multi-Family', 'For Sale', 9, 6, 4200, 'https://via.placeholder.com/400x300?text=Triplex');

-- --------------------------------------------------------

--
-- Table structure for table `property`
--

CREATE TABLE `property` (
  `prop_id` int(11) NOT NULL,
  `address` varchar(255) NOT NULL,
  `type` enum('House','Apartment','Condo','Villa','Land') NOT NULL,
  `bedrooms` int(11) DEFAULT NULL,
  `price` decimal(15,2) NOT NULL,
  `status` enum('Active','Sold','Pending','Rented','Off Market') DEFAULT 'Active',
  `agent_id` int(11) DEFAULT NULL,
  `listing_date` date NOT NULL,
  `city` varchar(100) DEFAULT '',
  `state` varchar(50) DEFAULT '',
  `zip_code` varchar(20) DEFAULT '',
  `bathrooms` decimal(3,1) DEFAULT NULL,
  `square_feet` int(11) DEFAULT NULL,
  `description` text DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `property`
--

INSERT INTO `property` (`prop_id`, `address`, `type`, `bedrooms`, `price`, `status`, `agent_id`, `listing_date`, `city`, `state`, `zip_code`, `bathrooms`, `square_feet`, `description`) VALUES
(1, '123 Main St, Downtown', 'House', 3, 350000.00, 'Pending', 1, '2025-09-01', '', '', '', 0.0, 0, ''),
(2, '456 Oak Ave, Westside', 'Apartment', 2, 225000.00, 'Active', 1, '2025-10-20', '', '', '', 0.0, 0, ''),
(3, '789 Pine Rd, Hillside', 'Villa', 4, 550000.00, 'Pending', 2, '2025-11-10', '', '', '', 0.0, 0, ''),
(4, 'plot 20', 'Apartment', 4, 500000.00, 'Active', 2, '2025-11-19', '', '', '', 0.0, 0, '');

-- --------------------------------------------------------

--
-- Table structure for table `property_images`
--

CREATE TABLE `property_images` (
  `image_id` int(11) NOT NULL,
  `prop_id` int(11) DEFAULT NULL,
  `image_url` varchar(500) NOT NULL,
  `is_primary` tinyint(1) DEFAULT 0,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `property_offers`
--

CREATE TABLE `property_offers` (
  `offer_id` int(11) NOT NULL,
  `prop_id` int(11) NOT NULL,
  `buyer_name` varchar(100) NOT NULL,
  `buyer_email` varchar(100) NOT NULL,
  `buyer_phone` varchar(20) NOT NULL,
  `offer_amount` decimal(12,2) NOT NULL,
  `financing_type` varchar(50) DEFAULT NULL,
  `contingencies` varchar(100) DEFAULT NULL,
  `closing_date` date DEFAULT NULL,
  `message` text DEFAULT NULL,
  `status` enum('Pending','Accepted','Rejected','Countered') DEFAULT 'Pending',
  `submitted_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `responded_at` timestamp NULL DEFAULT NULL,
  `response_notes` text DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `property_viewings`
--

CREATE TABLE `property_viewings` (
  `viewing_id` int(11) NOT NULL,
  `prop_id` int(11) NOT NULL,
  `user_id` int(11) DEFAULT NULL,
  `user_name` varchar(100) NOT NULL,
  `user_email` varchar(100) NOT NULL,
  `user_phone` varchar(20) DEFAULT NULL,
  `agent_id` int(11) DEFAULT NULL,
  `viewing_date` date NOT NULL,
  `viewing_time` time NOT NULL,
  `status` enum('Scheduled','Completed','Cancelled','Rescheduled','No Show') DEFAULT 'Scheduled',
  `notes` text DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `transaction`
--

CREATE TABLE `transaction` (
  `txn_id` int(11) NOT NULL,
  `offer_id` int(11) NOT NULL,
  `final_price` decimal(15,2) NOT NULL,
  `date` date NOT NULL,
  `status` enum('Closed','In Escrow','Cancelled') DEFAULT 'Closed'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `transaction`
--

INSERT INTO `transaction` (`txn_id`, `offer_id`, `final_price`, `date`, `status`) VALUES
(2, 2, 560000.00, '2025-11-19', 'In Escrow'),
(3, 1, 340000.00, '2025-11-20', 'In Escrow');

-- --------------------------------------------------------

--
-- Table structure for table `users`
--

CREATE TABLE `users` (
  `user_id` int(11) NOT NULL,
  `username` varchar(100) NOT NULL,
  `password_hash` varchar(255) NOT NULL,
  `email` varchar(150) DEFAULT NULL,
  `name` varchar(150) NOT NULL,
  `contact` varchar(50) DEFAULT NULL,
  `role` enum('admin','agent','client') NOT NULL DEFAULT 'client',
  `license_no` varchar(50) DEFAULT NULL COMMENT 'Only for agents',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `users`
--

INSERT INTO `users` (`user_id`, `username`, `password_hash`, `email`, `name`, `contact`, `role`, `license_no`, `created_at`) VALUES
(1, 'admin_user', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'admin@realestate.com', 'System Administrator', '555-0001', 'admin', NULL, '2025-11-19 18:46:11'),
(2, 'sarah_agent', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'sarah@realestate.com', 'Sarah Johnson', '555-1001', 'agent', 'L1001', '2025-11-19 18:46:11'),
(3, 'john_agent', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'john@realestate.com', 'John Smith', '555-1002', 'agent', 'L1002', '2025-11-19 18:46:11'),
(4, 'alice_client', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'alice@client.com', 'Alice Brown', '555-2001', 'client', NULL, '2025-11-19 18:46:11'),
(5, 'bob_client', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'bob@client.com', 'Bob Davis', '555-2002', 'client', NULL, '2025-11-19 18:46:11'),
(6, 'charlie_investor', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'charlie@investor.com', 'Charlie Wilson', '555-3001', 'client', NULL, '2025-11-19 18:46:11');

-- --------------------------------------------------------

--
-- Table structure for table `viewing`
--

CREATE TABLE `viewing` (
  `viewing_id` int(11) NOT NULL,
  `prop_id` int(11) NOT NULL,
  `client_id` int(11) NOT NULL,
  `agent_id` int(11) NOT NULL,
  `datetime` datetime NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `viewing`
--

INSERT INTO `viewing` (`viewing_id`, `prop_id`, `client_id`, `agent_id`, `datetime`) VALUES
(1, 1, 1, 1, '2025-11-15 10:00:00'),
(2, 3, 2, 2, '2025-11-16 14:30:00');

-- --------------------------------------------------------

--
-- Structure for view `active_listings`
--
DROP TABLE IF EXISTS `active_listings`;

CREATE ALGORITHM=UNDEFINED DEFINER=`root`@`localhost` SQL SECURITY DEFINER VIEW `active_listings`  AS SELECT `p`.`prop_id` AS `prop_id`, `p`.`address` AS `address`, `p`.`type` AS `type`, `p`.`bedrooms` AS `bedrooms`, `p`.`price` AS `price`, `p`.`listing_date` AS `listing_date`, `a`.`name` AS `agent_name`, `a`.`contact` AS `agent_contact` FROM (`property` `p` join `agent` `a` on(`p`.`agent_id` = `a`.`agent_id`)) WHERE `p`.`status` = 'Active' ORDER BY `p`.`listing_date` DESC ;

--
-- Indexes for dumped tables
--

--
-- Indexes for table `admin`
--
ALTER TABLE `admin`
  ADD PRIMARY KEY (`admin_id`),
  ADD UNIQUE KEY `username` (`username`);

--
-- Indexes for table `agent`
--
ALTER TABLE `agent`
  ADD PRIMARY KEY (`agent_id`),
  ADD UNIQUE KEY `license_no` (`license_no`);

--
-- Indexes for table `appointments`
--
ALTER TABLE `appointments`
  ADD PRIMARY KEY (`appointment_id`),
  ADD KEY `property_id` (`property_id`),
  ADD KEY `client_id` (`client_id`),
  ADD KEY `agent_id` (`agent_id`);

--
-- Indexes for table `client`
--
ALTER TABLE `client`
  ADD PRIMARY KEY (`client_id`);

--
-- Indexes for table `clients`
--
ALTER TABLE `clients`
  ADD PRIMARY KEY (`client_id`),
  ADD UNIQUE KEY `email` (`email`);

--
-- Indexes for table `offer`
--
ALTER TABLE `offer`
  ADD PRIMARY KEY (`offer_id`),
  ADD KEY `prop_id` (`prop_id`),
  ADD KEY `client_id` (`client_id`);

--
-- Indexes for table `offers`
--
ALTER TABLE `offers`
  ADD PRIMARY KEY (`offer_id`),
  ADD KEY `property_id` (`property_id`),
  ADD KEY `client_id` (`client_id`);

--
-- Indexes for table `properties`
--
ALTER TABLE `properties`
  ADD PRIMARY KEY (`property_id`),
  ADD KEY `agent_id` (`agent_id`);

--
-- Indexes for table `property`
--
ALTER TABLE `property`
  ADD PRIMARY KEY (`prop_id`),
  ADD KEY `agent_id` (`agent_id`);

--
-- Indexes for table `property_images`
--
ALTER TABLE `property_images`
  ADD PRIMARY KEY (`image_id`),
  ADD KEY `prop_id` (`prop_id`);

--
-- Indexes for table `property_offers`
--
ALTER TABLE `property_offers`
  ADD PRIMARY KEY (`offer_id`),
  ADD KEY `idx_prop_id` (`prop_id`),
  ADD KEY `idx_status` (`status`);

--
-- Indexes for table `property_viewings`
--
ALTER TABLE `property_viewings`
  ADD PRIMARY KEY (`viewing_id`),
  ADD KEY `agent_id` (`agent_id`),
  ADD KEY `idx_user_id` (`user_id`),
  ADD KEY `idx_prop_id` (`prop_id`),
  ADD KEY `idx_status` (`status`);

--
-- Indexes for table `transaction`
--
ALTER TABLE `transaction`
  ADD PRIMARY KEY (`txn_id`),
  ADD UNIQUE KEY `offer_id` (`offer_id`);

--
-- Indexes for table `users`
--
ALTER TABLE `users`
  ADD PRIMARY KEY (`user_id`),
  ADD UNIQUE KEY `username` (`username`),
  ADD UNIQUE KEY `email` (`email`);

--
-- Indexes for table `viewing`
--
ALTER TABLE `viewing`
  ADD PRIMARY KEY (`viewing_id`),
  ADD KEY `prop_id` (`prop_id`),
  ADD KEY `client_id` (`client_id`),
  ADD KEY `agent_id` (`agent_id`);

--
-- AUTO_INCREMENT for dumped tables
--

--
-- AUTO_INCREMENT for table `admin`
--
ALTER TABLE `admin`
  MODIFY `admin_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=3;

--
-- AUTO_INCREMENT for table `agent`
--
ALTER TABLE `agent`
  MODIFY `agent_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=3;

--
-- AUTO_INCREMENT for table `appointments`
--
ALTER TABLE `appointments`
  MODIFY `appointment_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=9;

--
-- AUTO_INCREMENT for table `client`
--
ALTER TABLE `client`
  MODIFY `client_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=3;

--
-- AUTO_INCREMENT for table `clients`
--
ALTER TABLE `clients`
  MODIFY `client_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=14;

--
-- AUTO_INCREMENT for table `offer`
--
ALTER TABLE `offer`
  MODIFY `offer_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=3;

--
-- AUTO_INCREMENT for table `offers`
--
ALTER TABLE `offers`
  MODIFY `offer_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=9;

--
-- AUTO_INCREMENT for table `properties`
--
ALTER TABLE `properties`
  MODIFY `property_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=9;

--
-- AUTO_INCREMENT for table `property`
--
ALTER TABLE `property`
  MODIFY `prop_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=5;

--
-- AUTO_INCREMENT for table `property_images`
--
ALTER TABLE `property_images`
  MODIFY `image_id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `property_offers`
--
ALTER TABLE `property_offers`
  MODIFY `offer_id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `property_viewings`
--
ALTER TABLE `property_viewings`
  MODIFY `viewing_id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `transaction`
--
ALTER TABLE `transaction`
  MODIFY `txn_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=4;

--
-- AUTO_INCREMENT for table `users`
--
ALTER TABLE `users`
  MODIFY `user_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=7;

--
-- AUTO_INCREMENT for table `viewing`
--
ALTER TABLE `viewing`
  MODIFY `viewing_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=3;

--
-- Constraints for dumped tables
--

--
-- Constraints for table `appointments`
--
ALTER TABLE `appointments`
  ADD CONSTRAINT `appointments_ibfk_1` FOREIGN KEY (`property_id`) REFERENCES `properties` (`property_id`) ON DELETE CASCADE,
  ADD CONSTRAINT `appointments_ibfk_2` FOREIGN KEY (`client_id`) REFERENCES `users` (`user_id`) ON DELETE CASCADE,
  ADD CONSTRAINT `appointments_ibfk_3` FOREIGN KEY (`agent_id`) REFERENCES `users` (`user_id`) ON DELETE CASCADE;

--
-- Constraints for table `offer`
--
ALTER TABLE `offer`
  ADD CONSTRAINT `offer_ibfk_1` FOREIGN KEY (`prop_id`) REFERENCES `property` (`prop_id`),
  ADD CONSTRAINT `offer_ibfk_2` FOREIGN KEY (`client_id`) REFERENCES `client` (`client_id`);

--
-- Constraints for table `offers`
--
ALTER TABLE `offers`
  ADD CONSTRAINT `offers_ibfk_1` FOREIGN KEY (`property_id`) REFERENCES `properties` (`property_id`) ON DELETE CASCADE,
  ADD CONSTRAINT `offers_ibfk_2` FOREIGN KEY (`client_id`) REFERENCES `users` (`user_id`) ON DELETE CASCADE;

--
-- Constraints for table `properties`
--
ALTER TABLE `properties`
  ADD CONSTRAINT `properties_ibfk_1` FOREIGN KEY (`agent_id`) REFERENCES `users` (`user_id`) ON DELETE CASCADE;

--
-- Constraints for table `property`
--
ALTER TABLE `property`
  ADD CONSTRAINT `property_ibfk_1` FOREIGN KEY (`agent_id`) REFERENCES `agent` (`agent_id`);

--
-- Constraints for table `property_images`
--
ALTER TABLE `property_images`
  ADD CONSTRAINT `property_images_ibfk_1` FOREIGN KEY (`prop_id`) REFERENCES `property` (`prop_id`) ON DELETE CASCADE;

--
-- Constraints for table `property_offers`
--
ALTER TABLE `property_offers`
  ADD CONSTRAINT `property_offers_ibfk_1` FOREIGN KEY (`prop_id`) REFERENCES `property` (`prop_id`) ON DELETE CASCADE;

--
-- Constraints for table `property_viewings`
--
ALTER TABLE `property_viewings`
  ADD CONSTRAINT `property_viewings_ibfk_1` FOREIGN KEY (`prop_id`) REFERENCES `property` (`prop_id`) ON DELETE CASCADE,
  ADD CONSTRAINT `property_viewings_ibfk_2` FOREIGN KEY (`agent_id`) REFERENCES `agent` (`agent_id`) ON DELETE SET NULL;

--
-- Constraints for table `transaction`
--
ALTER TABLE `transaction`
  ADD CONSTRAINT `transaction_ibfk_1` FOREIGN KEY (`offer_id`) REFERENCES `offer` (`offer_id`);

--
-- Constraints for table `viewing`
--
ALTER TABLE `viewing`
  ADD CONSTRAINT `viewing_ibfk_1` FOREIGN KEY (`prop_id`) REFERENCES `property` (`prop_id`),
  ADD CONSTRAINT `viewing_ibfk_2` FOREIGN KEY (`client_id`) REFERENCES `client` (`client_id`),
  ADD CONSTRAINT `viewing_ibfk_3` FOREIGN KEY (`agent_id`) REFERENCES `agent` (`agent_id`);

DELIMITER $$
--
-- Triggers to keep agent and users tables in sync
--
DROP TRIGGER IF EXISTS `trg_agent_after_insert`$$
CREATE TRIGGER `trg_agent_after_insert` AFTER INSERT ON `agent`
FOR EACH ROW
BEGIN
    INSERT INTO `users` (`username`, `password_hash`, `email`, `name`, `contact`, `role`, `license_no`)
    VALUES (NEW.`license_no`, NEW.`password`, NEW.`email`, NEW.`name`, NEW.`contact`, 'agent', NEW.`license_no`)
    ON DUPLICATE KEY UPDATE
        `password_hash` = VALUES(`password_hash`),
        `email` = VALUES(`email`),
        `name` = VALUES(`name`),
        `contact` = VALUES(`contact`),
        `license_no` = VALUES(`license_no`);
END$$

DROP TRIGGER IF EXISTS `trg_agent_after_update`$$
CREATE TRIGGER `trg_agent_after_update` AFTER UPDATE ON `agent`
FOR EACH ROW
BEGIN
    UPDATE `users`
    SET
        `username` = NEW.`license_no`,
        `password_hash` = NEW.`password`,
        `email` = NEW.`email`,
        `name` = NEW.`name`,
        `contact` = NEW.`contact`,
        `license_no` = NEW.`license_no`
    WHERE `license_no` = OLD.`license_no`;
END$$

DROP TRIGGER IF EXISTS `trg_agent_after_delete`$$
CREATE TRIGGER `trg_agent_after_delete` AFTER DELETE ON `agent`
FOR EACH ROW
BEGIN
    DELETE FROM `users`
    WHERE `license_no` = OLD.`license_no`;
END$$
DELIMITER ;

--
-- Ensure existing agent rows have corresponding users
--
INSERT INTO `users` (`username`, `password_hash`, `email`, `name`, `contact`, `role`, `license_no`)
SELECT a.`license_no`, a.`password`, a.`email`, a.`name`, a.`contact`, 'agent', a.`license_no`
FROM `agent` a
LEFT JOIN `users` u ON u.`license_no` = a.`license_no`
WHERE u.`user_id` IS NULL;

COMMIT;

/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
