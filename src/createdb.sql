-- phpMyAdmin SQL Dump
-- version 5.2.1
-- https://www.phpmyadmin.net/
--
-- Host: 127.0.0.1
-- Generation Time: Dec 20, 2026 at 06:19 PM
-- Server version: 10.4.32-MariaDB
-- PHP Version: 8.2.12
--
-- Copyright susstevedev 2026
-- This script is subject to the Gr8Brik.rf.gd terms and conditions (http://gr8brik.rf.gd/terms.php)

SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
START TRANSACTION;
SET time_zone = "+00:00";


/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!40101 SET NAMES utf8mb4 */;

--
-- Database: `gr8brik_master`
--
CREATE DATABASE IF NOT EXISTS `gr8brik_master` DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci;
USE `gr8brik_master`;

-- --------------------------------------------------------

--
-- Table structure for table `analytics`
--

CREATE TABLE `analytics` (
  `id` int(11) NOT NULL,
  `their_name` varchar(255) DEFAULT NULL,
  `my_name` varchar(255) DEFAULT NULL,
  `my_user` int(11) NOT NULL COMMENT 'UserID of person who submitted analytics',
  `their_user` int(11) NOT NULL COMMENT 'UserID of person who was viewed by the person who submitted analytics',
  `content_string` varchar(255) DEFAULT NULL,
  `time` timestamp NOT NULL DEFAULT current_timestamp(),
  `type` enum('user','creation','forum') NOT NULL
) ENGINE=InnoDB;

-- --------------------------------------------------------

--
-- Table structure for table `appeals`
--

CREATE TABLE `appeals` (
  `id` int(255) NOT NULL,
  `user` int(255) NOT NULL,
  `reason` varchar(1000) NOT NULL,
  `end_date` varchar(1000) NOT NULL
) ENGINE=InnoDB;

-- --------------------------------------------------------

--
-- Table structure for table `attachments`
--

CREATE TABLE `attachments` (
  `id` int(11) NOT NULL,
  `md5` varchar(255) NOT NULL,
  `userid` int(11) DEFAULT NULL,
  `timestamp` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  `url` varchar(255) NOT NULL,
  `name` varchar(255) NOT NULL,
  `mime` varchar(50) DEFAULT NULL,
  `delete_url` varchar(255) DEFAULT NULL,
  `is_deleted` tinyint(1) NOT NULL
) ENGINE=InnoDB;

-- --------------------------------------------------------

--
-- Table structure for table `bans`
--

CREATE TABLE `bans` (
  `id` int(255) NOT NULL,
  `user` int(255) NOT NULL,
  `email` varchar(255) NOT NULL,
  `reason` varchar(1000) NOT NULL,
  `start_date` varchar(1000) NOT NULL,
  `end_date` varchar(1000) NOT NULL
) ENGINE=InnoDB;

-- --------------------------------------------------------

--
-- Table structure for table `blacklist`
--

CREATE TABLE `blacklist` (
  `id` int(11) NOT NULL,
  `value` varchar(255) NOT NULL,
  `userid` int(11) DEFAULT NULL,
  `type` enum('username','email','userid') NOT NULL,
  `reason` varchar(255) DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  `ignore_at` timestamp NULL DEFAULT current_timestamp()
) ENGINE=InnoDB;

-- --------------------------------------------------------

--
-- Table structure for table `comments`
--

CREATE TABLE `comments` (
  `id` int(255) NOT NULL,
  `user` int(255) NOT NULL,
  `model` int(255) NOT NULL,
  `comment` varchar(500) NOT NULL,
  `parent` int(11) DEFAULT NULL,
  `root_id` int(11) DEFAULT NULL,
  `depth` int(11) NOT NULL,
  `votes` int(255) NOT NULL,
  `is_op` tinyint(1) NOT NULL,
  `hidden` tinyint(1) NOT NULL,
  `date` varchar(255) NOT NULL,
  `edited_at` bigint(255) NOT NULL
) ENGINE=InnoDB;

-- --------------------------------------------------------

--
-- Table structure for table `comment_votes`
--

CREATE TABLE `comment_votes` (
  `id` int(255) NOT NULL,
  `comment_id` int(255) NOT NULL,
  `model_id` int(255) DEFAULT NULL,
  `user_id` int(255) NOT NULL,
  `user_name` varchar(255) DEFAULT NULL
) ENGINE=InnoDB;

-- --------------------------------------------------------

--
-- Table structure for table `direct_message`
--

CREATE TABLE `direct_message` (
  `id` int(11) NOT NULL,
  `userid` int(11) NOT NULL,
  `groupid` int(11) DEFAULT NULL,
  `message` text NOT NULL,
  `timestamp` int(11) NOT NULL
) ENGINE=InnoDB;

-- --------------------------------------------------------

--
-- Table structure for table `follow`
--

CREATE TABLE `follow` (
  `id` int(50) NOT NULL,
  `userid` int(255) NOT NULL,
  `profileid` int(255) NOT NULL,
  `date` int(255) NOT NULL
) ENGINE=InnoDB;

-- --------------------------------------------------------

--
-- Table structure for table `forum_categories`
--

CREATE TABLE `forum_categories` (
  `id` int(11) NOT NULL,
  `name` varchar(50) NOT NULL,
  `description` varchar(100) NOT NULL,
  `slug` varchar(50) NOT NULL
) ENGINE=InnoDB;

-- --------------------------------------------------------

--
-- Table structure for table `forum_posts`
--

CREATE TABLE `forum_posts` (
  `id` int(11) NOT NULL,
  `thread` int(11) NOT NULL,
  `userid` int(11) DEFAULT NULL,
  `parent` int(11) DEFAULT NULL,
  `content` text NOT NULL,
  `created` timestamp NOT NULL DEFAULT current_timestamp(),
  `edited` timestamp NULL DEFAULT NULL,
  `is_removed` tinyint(1) NOT NULL
) ENGINE=InnoDB;

-- --------------------------------------------------------

--
-- Table structure for table `forum_threads`
--

CREATE TABLE `forum_threads` (
  `id` int(11) NOT NULL,
  `category` int(11) NOT NULL,
  `userid` int(11) NOT NULL,
  `title` varchar(255) NOT NULL,
  `is_pinned` tinyint(1) NOT NULL,
  `is_locked` tinyint(1) NOT NULL,
  `is_removed` tinyint(1) NOT NULL,
  `created` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  `views` int(11) NOT NULL,
  `last_active` timestamp NOT NULL DEFAULT current_timestamp(),
  `page` int(11) NOT NULL,
  `posted_by` int(11) DEFAULT NULL
) ENGINE=InnoDB;

-- --------------------------------------------------------

--
-- Table structure for table `ip_bans`
--

CREATE TABLE `ip_bans` (
  `id` int(11) NOT NULL,
  `ip` varchar(15) NOT NULL,
  `ban_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `ban_until` timestamp NOT NULL DEFAULT current_timestamp(),
  `reason` varchar(256) NOT NULL DEFAULT '[no reason given]'
) ENGINE=InnoDB;

-- --------------------------------------------------------

--
-- Table structure for table `messages`
--

CREATE TABLE `messages` (
  `id` int(255) NOT NULL,
  `userid` int(255) NOT NULL,
  `username` varchar(50) NOT NULL,
  `title` varchar(255) NOT NULL,
  `content` varchar(5000) NOT NULL,
  `parent` int(255) NOT NULL,
  `last_posted` int(255) NOT NULL,
  `last_active_time` int(255) NOT NULL,
  `last_page` int(255) NOT NULL,
  `status` enum('pinned','pinnedLocked','deleted','nolist','locked','general') NOT NULL,
  `timestamp` varchar(255) NOT NULL,
  `edited` varchar(255) NOT NULL,
  `views` int(255) NOT NULL,
  `deleted_at` datetime DEFAULT NULL
) ENGINE=InnoDB;

-- --------------------------------------------------------

--
-- Table structure for table `message_group`
--

CREATE TABLE `message_group` (
  `id` int(11) NOT NULL,
  `is_group` tinyint(1) NOT NULL,
  `is_removed` tinyint(1) NOT NULL,
  `group_name` varchar(50) DEFAULT NULL,
  `timestamp` datetime NOT NULL,
  `userid` int(11) NOT NULL,
  `profileid` int(11) NOT NULL
) ENGINE=InnoDB;

-- --------------------------------------------------------

--
-- Table structure for table `message_users`
--

CREATE TABLE `message_users` (
  `groupid` int(11) NOT NULL,
  `userid` int(11) NOT NULL,
  `admin` tinyint(1) NOT NULL,
  `joined` datetime NOT NULL
) ENGINE=InnoDB;

-- --------------------------------------------------------

--
-- Table structure for table `model`
--

CREATE TABLE `model` (
  `id` int(255) NOT NULL,
  `pub_id` varchar(30) NOT NULL,
  `user` int(255) NOT NULL,
  `model` varchar(255) NOT NULL,
  `name` varchar(255) NOT NULL,
  `description` varchar(10000) NOT NULL,
  `date` varchar(255) NOT NULL,
  `size` int(11) NOT NULL,
  `screenshot` varchar(255) NOT NULL,
  `visibility` enum('public','unlisted','private') NOT NULL DEFAULT 'private',
  `can_edit` tinyint(1) NOT NULL,
  `removed` int(255) NOT NULL,
  `removed_by` varchar(255) DEFAULT NULL,
  `removed_at` timestamp NULL DEFAULT NULL,
  `feature` tinyint(1) NOT NULL,
  `replies_enabled` tinyint(1) NOT NULL,
  `legacy` tinyint(1) NOT NULL DEFAULT 0,
  `views` int(11) NOT NULL,
  `likes` int(255) NOT NULL,
  `replies` int(255) NOT NULL
) ENGINE=InnoDB;

-- --------------------------------------------------------

--
-- Table structure for table `model_tags`
--

CREATE TABLE `model_tags` (
  `id` int(255) NOT NULL,
  `model_id` int(255) NOT NULL,
  `tag_id` int(255) NOT NULL
) ENGINE=InnoDB;

-- --------------------------------------------------------

--
-- Table structure for table `notifications`
--

CREATE TABLE `notifications` (
  `id` int(255) NOT NULL,
  `user` int(255) NOT NULL,
  `profile` int(255) NOT NULL,
  `category` int(255) NOT NULL,
  `category2` enum('comment','follow','creation','direct_message','forum_reply','creation_fav','creation_remove','comment_remove','comment_reply') DEFAULT NULL,
  `content` int(255) NOT NULL,
  `is_read` tinyint(1) NOT NULL,
  `timestamp` varchar(255) NOT NULL
) ENGINE=InnoDB;

-- --------------------------------------------------------

--
-- Table structure for table `parts`
--

CREATE TABLE `parts` (
  `id` int(255) NOT NULL,
  `timestamp` datetime NOT NULL,
  `name` text NOT NULL,
  `userid` int(255) NOT NULL,
  `part` varchar(255) NOT NULL,
  `color` int(255) NOT NULL,
  `texture` text NOT NULL,
  `thumbnail` text NOT NULL,
  `attachment_id` int(255) NOT NULL,
  `reference` text NOT NULL,
  `matrix_local` varchar(255) NOT NULL,
  `matrix_world` varchar(255) NOT NULL,
  `size` varchar(255) NOT NULL
) ENGINE=InnoDB;

-- --------------------------------------------------------

--
-- Table structure for table `php_sessions`
--

CREATE TABLE `php_sessions` (
  `id` varchar(128) NOT NULL,
  `data` text NOT NULL,
  `timestamp` int(11) NOT NULL,
  `ip` varchar(128) NOT NULL,
  `ua` varchar(255) DEFAULT NULL,
  `userid` int(255) DEFAULT NULL,
  `active` tinyint(1) NOT NULL
) ENGINE=InnoDB;

-- --------------------------------------------------------

--
-- Table structure for table `pwd_resets`
--

CREATE TABLE `pwd_resets` (
  `email` varchar(255) NOT NULL,
  `token` varchar(65) NOT NULL,
  `expires` datetime NOT NULL
) ENGINE=InnoDB;

-- --------------------------------------------------------

--
-- Table structure for table `reported`
--

CREATE TABLE `reported` (
  `id` varchar(255) NOT NULL,
  `build` int(255) NOT NULL,
  `reason` varchar(255) NOT NULL,
  `user` int(255) NOT NULL,
  `date` datetime NOT NULL
) ENGINE=InnoDB;

-- --------------------------------------------------------

--
-- Table structure for table `reports`
--

CREATE TABLE `reports` (
  `id` int(11) NOT NULL,
  `reportable_id` int(11) NOT NULL,
  `reportable_type` enum('creation','comment','profile','direct_message') NOT NULL,
  `reason` enum('violent','misinformation','inappropriate','harrasing-me','spam','other','underage','copyright') NOT NULL,
  `description` varchar(500) DEFAULT NULL,
  `reporter_user_id` int(11) NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB;

-- --------------------------------------------------------

--
-- Table structure for table `sessions`
--

CREATE TABLE `sessions` (
  `id` varchar(255) NOT NULL,
  `login_from` varchar(255) NOT NULL,
  `user_agent` varchar(255) NOT NULL,
  `user` int(255) NOT NULL,
  `password` text NOT NULL,
  `timestamp` varchar(255) NOT NULL,
  `remember` tinyint(1) NOT NULL
) ENGINE=InnoDB;

-- --------------------------------------------------------

--
-- Table structure for table `subscriptions`
--

CREATE TABLE `subscriptions` (
  `id` int(11) NOT NULL,
  `userid` int(11) DEFAULT NULL,
  `content` int(11) NOT NULL,
  `category` enum('comment','follow','creation','direct_message','forum_reply','creation_fav','creation_remove','comment_remove','comment_reply') NOT NULL,
  `timestamp` int(255) NOT NULL
) ENGINE=InnoDB;

-- --------------------------------------------------------

--
-- Table structure for table `tags`
--

CREATE TABLE `tags` (
  `id` int(11) NOT NULL,
  `tag_name` varchar(255) NOT NULL,
  `tag_author` int(11) NOT NULL
) ENGINE=InnoDB;

-- --------------------------------------------------------

--
-- Table structure for table `users`
--

CREATE TABLE `users` (
  `id` int(255) NOT NULL,
  `blog_user_id` varchar(255) NOT NULL,
  `github_id` varchar(255) DEFAULT NULL,
  `google_id` varchar(255) DEFAULT NULL,
  `username` varchar(128) NOT NULL,
  `email` varchar(255) NOT NULL,
  `password` varchar(255) DEFAULT NULL,
  `salt` varchar(255) DEFAULT NULL,
  `ip` varchar(255) NOT NULL,
  `verify_token` varchar(255) DEFAULT NULL,
  `alert` int(255) NOT NULL,
  `admin` tinyint(1) NOT NULL,
  `picture` varchar(255) DEFAULT NULL,
  `banner` varchar(255) DEFAULT NULL,
  `deactive` varchar(50) DEFAULT NULL,
  `suspended` tinyint(1) NOT NULL,
  `description` varchar(5000) NOT NULL,
  `twitter` varchar(16) NOT NULL,
  `bsky` varchar(128) NOT NULL,
  `age` varchar(255) NOT NULL,
  `changed` int(255) NOT NULL
) ENGINE=InnoDB;

-- --------------------------------------------------------

--
-- Table structure for table `user_bans`
--

CREATE TABLE `user_bans` (
  `id` int(255) NOT NULL,
  `userid` int(255) NOT NULL,
  `banned_by` int(255) DEFAULT NULL,
  `reason` enum('violent','misinformation','inappropriate','harrasing-me','spam','other','underage','copyright') NOT NULL,
  `note` text DEFAULT NULL,
  `ip` varchar(255) DEFAULT NULL,
  `created` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  `expires` timestamp NULL DEFAULT NULL,
  `revoked` timestamp NULL DEFAULT NULL
) ENGINE=InnoDB;

-- --------------------------------------------------------

--
-- Table structure for table `user_blocks`
--

CREATE TABLE `user_blocks` (
  `id` int(255) NOT NULL,
  `userid` int(255) NOT NULL,
  `profileid` int(255) NOT NULL,
  `reason` varchar(500) DEFAULT NULL COMMENT 'block reason',
  `date` varchar(255) NOT NULL
) ENGINE=InnoDB;

-- --------------------------------------------------------

--
-- Table structure for table `user_profiles`
--

CREATE TABLE `user_profiles` (
  `userid` int(255) NOT NULL,
  `picture` varchar(255) DEFAULT NULL,
  `picture_small` varchar(255) DEFAULT NULL,
  `banner` varchar(255) DEFAULT NULL,
  `twitter` varchar(16) DEFAULT NULL,
  `bsky` varchar(50) DEFAULT NULL,
  `private_profile` tinyint(1) NOT NULL,
  `verified_badge` tinyint(1) NOT NULL,
  `description` varchar(5000) DEFAULT NULL
) ENGINE=InnoDB;

-- --------------------------------------------------------

--
-- Table structure for table `votes`
--

CREATE TABLE `votes` (
  `id` int(255) NOT NULL,
  `creation` int(255) NOT NULL,
  `user` int(255) NOT NULL,
  `vote` int(255) NOT NULL
) ENGINE=InnoDB;

-- --------------------------------------------------------

--
-- Table structure for table `warnings`
--

CREATE TABLE `warnings` (
  `id` int(11) NOT NULL,
  `user` int(11) NOT NULL,
  `reason` varchar(255) NOT NULL,
  `timestamp` varchar(255) NOT NULL,
  `seen` tinyint(1) NOT NULL
) ENGINE=InnoDB;

--
-- Indexes for dumped tables
--

--
-- Indexes for table `analytics`
--
ALTER TABLE `analytics`
  ADD PRIMARY KEY (`id`);

--
-- Indexes for table `appeals`
--
ALTER TABLE `appeals`
  ADD PRIMARY KEY (`id`);

--
-- Indexes for table `attachments`
--
ALTER TABLE `attachments`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `md5` (`md5`);

--
-- Indexes for table `bans`
--
ALTER TABLE `bans`
  ADD PRIMARY KEY (`id`);

--
-- Indexes for table `blacklist`
--
ALTER TABLE `blacklist`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `unique_type_value` (`type`,`value`),
  ADD UNIQUE KEY `userid` (`userid`);

--
-- Indexes for table `comments`
--
ALTER TABLE `comments`
  ADD PRIMARY KEY (`id`);

--
-- Indexes for table `comment_votes`
--
ALTER TABLE `comment_votes`
  ADD PRIMARY KEY (`id`);

--
-- Indexes for table `direct_message`
--
ALTER TABLE `direct_message`
  ADD PRIMARY KEY (`id`);

--
-- Indexes for table `follow`
--
ALTER TABLE `follow`
  ADD PRIMARY KEY (`id`);

--
-- Indexes for table `forum_categories`
--
ALTER TABLE `forum_categories`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `slug` (`slug`);

--
-- Indexes for table `forum_posts`
--
ALTER TABLE `forum_posts`
  ADD PRIMARY KEY (`id`);

--
-- Indexes for table `forum_threads`
--
ALTER TABLE `forum_threads`
  ADD PRIMARY KEY (`id`);

--
-- Indexes for table `ip_bans`
--
ALTER TABLE `ip_bans`
  ADD PRIMARY KEY (`id`);

--
-- Indexes for table `messages`
--
ALTER TABLE `messages`
  ADD PRIMARY KEY (`id`);

--
-- Indexes for table `message_group`
--
ALTER TABLE `message_group`
  ADD PRIMARY KEY (`id`);

--
-- Indexes for table `message_users`
--
ALTER TABLE `message_users`
  ADD PRIMARY KEY (`groupid`,`userid`);

--
-- Indexes for table `model`
--
ALTER TABLE `model`
  ADD PRIMARY KEY (`id`);

--
-- Indexes for table `model_tags`
--
ALTER TABLE `model_tags`
  ADD PRIMARY KEY (`id`),
  ADD KEY `model_id` (`model_id`,`tag_id`);

--
-- Indexes for table `notifications`
--
ALTER TABLE `notifications`
  ADD PRIMARY KEY (`id`);

--
-- Indexes for table `parts`
--
ALTER TABLE `parts`
  ADD PRIMARY KEY (`id`);

--
-- Indexes for table `php_sessions`
--
ALTER TABLE `php_sessions`
  ADD PRIMARY KEY (`id`);

--
-- Indexes for table `pwd_resets`
--
ALTER TABLE `pwd_resets`
  ADD PRIMARY KEY (`token`);

--
-- Indexes for table `reported`
--
ALTER TABLE `reported`
  ADD PRIMARY KEY (`id`);

--
-- Indexes for table `reports`
--
ALTER TABLE `reports`
  ADD PRIMARY KEY (`id`),
  ADD KEY `reportable_id` (`reportable_id`,`reportable_type`);

--
-- Indexes for table `sessions`
--
ALTER TABLE `sessions`
  ADD PRIMARY KEY (`id`);

--
-- Indexes for table `subscriptions`
--
ALTER TABLE `subscriptions`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `userid` (`userid`,`content`,`category`);

--
-- Indexes for table `tags`
--
ALTER TABLE `tags`
  ADD PRIMARY KEY (`id`);

--
-- Indexes for table `users`
--
ALTER TABLE `users`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `username` (`username`);

--
-- Indexes for table `user_bans`
--
ALTER TABLE `user_bans`
  ADD PRIMARY KEY (`id`);

--
-- Indexes for table `user_blocks`
--
ALTER TABLE `user_blocks`
  ADD PRIMARY KEY (`id`);

--
-- Indexes for table `user_profiles`
--
ALTER TABLE `user_profiles`
  ADD PRIMARY KEY (`userid`);

--
-- Indexes for table `votes`
--
ALTER TABLE `votes`
  ADD PRIMARY KEY (`id`);

--
-- Indexes for table `warnings`
--
ALTER TABLE `warnings`
  ADD PRIMARY KEY (`id`);

--
-- AUTO_INCREMENT for dumped tables
--

--
-- AUTO_INCREMENT for table `analytics`
--
ALTER TABLE `analytics`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `appeals`
--
ALTER TABLE `appeals`
  MODIFY `id` int(255) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `attachments`
--
ALTER TABLE `attachments`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `bans`
--
ALTER TABLE `bans`
  MODIFY `id` int(255) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `blacklist`
--
ALTER TABLE `blacklist`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `comments`
--
ALTER TABLE `comments`
  MODIFY `id` int(255) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `comment_votes`
--
ALTER TABLE `comment_votes`
  MODIFY `id` int(255) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `direct_message`
--
ALTER TABLE `direct_message`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `follow`
--
ALTER TABLE `follow`
  MODIFY `id` int(50) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `forum_categories`
--
ALTER TABLE `forum_categories`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `forum_posts`
--
ALTER TABLE `forum_posts`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `forum_threads`
--
ALTER TABLE `forum_threads`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `ip_bans`
--
ALTER TABLE `ip_bans`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `messages`
--
ALTER TABLE `messages`
  MODIFY `id` int(255) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `message_group`
--
ALTER TABLE `message_group`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `model`
--
ALTER TABLE `model`
  MODIFY `id` int(255) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `model_tags`
--
ALTER TABLE `model_tags`
  MODIFY `id` int(255) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `notifications`
--
ALTER TABLE `notifications`
  MODIFY `id` int(255) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `parts`
--
ALTER TABLE `parts`
  MODIFY `id` int(255) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `reports`
--
ALTER TABLE `reports`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `subscriptions`
--
ALTER TABLE `subscriptions`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `tags`
--
ALTER TABLE `tags`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `users`
--
ALTER TABLE `users`
  MODIFY `id` int(255) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `user_bans`
--
ALTER TABLE `user_bans`
  MODIFY `id` int(255) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `user_blocks`
--
ALTER TABLE `user_blocks`
  MODIFY `id` int(255) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `votes`
--
ALTER TABLE `votes`
  MODIFY `id` int(255) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `warnings`
--
ALTER TABLE `warnings`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;
COMMIT;

/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
