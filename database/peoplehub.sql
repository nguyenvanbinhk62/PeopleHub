-- phpMyAdmin SQL Dump
-- version 5.2.3
-- https://www.phpmyadmin.net/
--
-- Host: 127.0.0.1
-- Generation Time: Dec 05, 2026 at 02:29 AM
-- Server version: 10.11.19-MariaDB
-- PHP Version: 8.5.13

SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
START TRANSACTION;
SET time_zone = "+00:00";


/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!40101 SET NAMES utf8mb4 */;

--
-- Database: `peoplehub`
--

-- --------------------------------------------------------

--
-- Table structure for table `activity_logs`
--

CREATE TABLE `activity_logs` (
  `id` int(10) UNSIGNED NOT NULL,
  `user_id` int(10) UNSIGNED DEFAULT NULL,
  `username` varchar(60) DEFAULT NULL,
  `action` varchar(30) NOT NULL,
  `description` varchar(500) DEFAULT NULL,
  `ip` varchar(45) DEFAULT NULL,
  `user_agent` varchar(255) DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `activity_logs`
--

INSERT INTO `activity_logs` (`id`, `user_id`, `username`, `action`, `description`, `ip`, `user_agent`, `created_at`) VALUES
(1, 5, 'leader1', 'schedule_change', 'Phân ca user #5 ngày 2026-12-03 → ca #3', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/158.0.0.0 Safari/537.36 Edg/158.0.0.0', '2026-12-02 16:31:20'),
(2, 5, 'leader1', 'schedule_change', 'Phân ca user #5 ngày 2026-12-03 → ca #2', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/158.0.0.0 Safari/537.36 Edg/158.0.0.0', '2026-12-02 16:31:22'),
(3, 1, 'admin', 'workflow_create', 'Tạo quy trình #10: Nghỉ phép - Trưởng phòng (2 bước)', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/158.0.0.0 Safari/537.36', '2026-12-02 16:36:33'),
(4, 1, 'admin', 'workflow_update', 'Sửa quy trình #9: Nhập lịch hàng loạt - Áp dụng chung (1 bước)', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/158.0.0.0 Safari/537.36', '2026-12-02 16:37:58'),
(5, 1, 'admin', 'workflow_update', 'Sửa quy trình #9: Nhập lịch hàng loạt - Áp dụng chung (2 bước)', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/158.0.0.0 Safari/537.36', '2026-12-02 16:38:35'),
(6, 1, 'admin', 'workflow_update', 'Sửa quy trình #3: Đổi/đăng ký ca - Công nhân (3 bước)', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/158.0.0.0 Safari/537.36', '2026-12-02 16:38:43'),
(7, 1, 'admin', 'workflow_update', 'Sửa quy trình #8: Đăng ký/đổi ca - Áp dụng chung (2 bước)', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/158.0.0.0 Safari/537.36', '2026-12-02 16:38:51'),
(8, 1, 'admin', 'workflow_update', 'Sửa quy trình #2: Nghỉ phép - Công nhân (4 bước)', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/158.0.0.0 Safari/537.36', '2026-12-02 16:44:01'),
(9, 1, 'admin', 'workflow_update', 'Sửa quy trình #3: Đổi/đăng ký ca - Công nhân (5 bước)', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/158.0.0.0 Safari/537.36', '2026-12-02 16:44:40'),
(10, 1, 'admin', 'workflow_delete', 'Xóa quy trình #4 Tăng ca - Nhân viên VP', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/158.0.0.0 Safari/537.36', '2026-12-02 16:45:12'),
(11, 1, 'admin', 'workflow_update', 'Sửa quy trình #6: Tăng ca - Áp dụng chung (3 bước)', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/158.0.0.0 Safari/537.36', '2026-12-02 16:45:30'),
(12, 1, 'admin', 'workflow_delete', 'Xóa quy trình #5 Nghỉ phép - Nhân viên VP', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/158.0.0.0 Safari/537.36', '2026-12-02 16:45:43'),
(13, 1, 'admin', 'workflow_update', 'Sửa quy trình #7: Nghỉ phép - Áp dụng chung (3 bước)', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/158.0.0.0 Safari/537.36', '2026-12-02 16:46:14'),
(14, 1, 'admin', 'workflow_update', 'Sửa quy trình #9: Nhập lịch hàng loạt - Áp dụng chung (3 bước)', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/158.0.0.0 Safari/537.36', '2026-12-02 16:46:42'),
(15, 1, 'admin', 'workflow_update', 'Sửa quy trình #8: Đăng ký/đổi ca - Áp dụng chung (3 bước)', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/158.0.0.0 Safari/537.36', '2026-12-02 16:47:03'),
(16, 1, 'admin', 'shift_change', 'Sửa ca làm: Ca chiều', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/158.0.0.0 Safari/537.36', '2026-12-02 16:48:41'),
(17, 1, 'admin', 'shift_change', 'Sửa ca làm: Ca sáng', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/158.0.0.0 Safari/537.36', '2026-12-02 16:48:50'),
(18, 1, 'admin', 'shift_change', 'Sửa ca làm: Ca đêm', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/158.0.0.0 Safari/537.36', '2026-12-02 16:49:00'),
(19, 1, 'admin', 'shift_change', 'Sửa ca làm: Ca hành chính', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/158.0.0.0 Safari/537.36', '2026-12-02 16:49:08'),
(20, 1, 'admin', 'shift_change', 'Thêm ca làm: Ca hành chính 1', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/158.0.0.0 Safari/537.36', '2026-12-02 16:50:37'),
(21, 1, 'admin', 'org_change', 'Thêm chức vụ: Admin', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/158.0.0.0 Safari/537.36', '2026-12-02 16:52:50'),
(22, 1, 'admin', 'org_change', 'Sửa chức vụ #1: Giám đốc', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/158.0.0.0 Safari/537.36', '2026-12-02 16:52:57'),
(23, 1, 'admin', 'org_change', 'Xóa chức vụ #9', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/158.0.0.0 Safari/537.36', '2026-12-02 16:53:17'),
(24, 1, 'admin', 'org_change', 'Thêm chức vụ: Admin', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/158.0.0.0 Safari/537.36', '2026-12-02 16:55:06'),
(25, 1, 'admin', 'employee_update', 'Sửa hồ sơ admin (#1)', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/158.0.0.0 Safari/537.36', '2026-12-02 16:55:34'),
(26, 1, 'admin', 'org_change', 'Thêm phòng ban: AD', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/158.0.0.0 Safari/537.36', '2026-12-02 16:55:50'),
(27, 1, 'admin', 'org_change', 'Sửa phòng ban #6: Admin', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/158.0.0.0 Safari/537.36', '2026-12-02 16:55:59'),
(28, 1, 'admin', 'employee_update', 'Sửa hồ sơ admin (#1)', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/158.0.0.0 Safari/537.36', '2026-12-02 16:56:36'),
(29, 1, 'admin', 'employee_create', 'Tạo nhân viên quocpro (NV011)', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/158.0.0.0 Safari/537.36', '2026-12-02 16:58:00'),
(30, 1, 'admin', 'employee_update', 'Sửa hồ sơ admin (#1)', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/158.0.0.0 Safari/537.36', '2026-12-02 16:58:25'),
(31, 1, 'admin', 'employee_update', 'Sửa hồ sơ admin1 (#11)', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/158.0.0.0 Safari/537.36', '2026-12-02 16:58:52'),
(32, 1, 'admin', 'employee_update', 'Sửa hồ sơ gd (#1)', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/158.0.0.0 Safari/537.36', '2026-12-02 16:59:01'),
(33, 1, 'admin', 'employee_update', 'Sửa hồ sơ admin (#11)', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/158.0.0.0 Safari/537.36', '2026-12-02 16:59:07'),
(34, 1, 'admin', 'logout', 'Đăng xuất', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/158.0.0.0 Safari/537.36', '2026-12-02 16:59:57'),
(35, 11, 'admin', 'login_fail', 'Sai mật khẩu / không tồn tại', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/158.0.0.0 Safari/537.36', '2026-12-02 17:00:02'),
(36, 11, 'admin', 'login_fail', 'Sai mật khẩu / không tồn tại', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/158.0.0.0 Safari/537.36', '2026-12-02 17:00:07'),
(37, 1, 'gd', 'login', 'Đăng nhập thành công', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/158.0.0.0 Safari/537.36', '2026-12-02 17:00:14'),
(38, 1, 'gd', 'password_reset', 'Reset mật khẩu của admin (#11) về mặc định', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/158.0.0.0 Safari/537.36', '2026-12-02 17:00:22'),
(39, 1, 'gd', 'logout', 'Đăng xuất', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/158.0.0.0 Safari/537.36', '2026-12-02 17:00:27'),
(40, 11, 'admin', 'login', 'Đăng nhập thành công', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/158.0.0.0 Safari/537.36', '2026-12-02 17:00:35'),
(41, 11, 'admin', 'password_change', 'Tự đổi mật khẩu', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/158.0.0.0 Safari/537.36', '2026-12-02 17:00:48');

-- --------------------------------------------------------

--
-- Table structure for table `answers`
--

CREATE TABLE `answers` (
  `id` int(10) UNSIGNED NOT NULL,
  `attempt_id` int(10) UNSIGNED NOT NULL,
  `question_id` int(10) UNSIGNED NOT NULL,
  `selected_option_id` int(10) UNSIGNED DEFAULT NULL,
  `answer_text` text DEFAULT NULL,
  `score` decimal(6,2) DEFAULT NULL,
  `feedback` text DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `approval_workflows`
--

CREATE TABLE `approval_workflows` (
  `id` int(10) UNSIGNED NOT NULL,
  `name` varchar(150) NOT NULL,
  `request_type` varchar(20) NOT NULL,
  `target_position_id` int(10) UNSIGNED DEFAULT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  `created_at` datetime NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `approval_workflows`
--

INSERT INTO `approval_workflows` (`id`, `name`, `request_type`, `target_position_id`, `is_active`, `created_at`) VALUES
(1, 'Tăng ca - Công nhân', 'OVERTIME', 6, 1, '2026-12-02 16:30:19'),
(2, 'Nghỉ phép - Công nhân', 'LEAVE', 6, 1, '2026-12-02 16:30:19'),
(3, 'Đổi/đăng ký ca - Công nhân', 'SHIFT', 6, 1, '2026-12-02 16:30:19'),
(6, 'Tăng ca - Áp dụng chung', 'OVERTIME', NULL, 1, '2026-12-02 16:30:19'),
(7, 'Nghỉ phép - Áp dụng chung', 'LEAVE', NULL, 1, '2026-12-02 16:30:19'),
(8, 'Đăng ký/đổi ca - Áp dụng chung', 'SHIFT', NULL, 1, '2026-12-02 16:30:19'),
(9, 'Nhập lịch hàng loạt - Áp dụng chung', 'SCHEDULE_BATCH', NULL, 1, '2026-12-02 16:30:19'),
(10, 'Nghỉ phép - Trưởng phòng', 'LEAVE', 2, 1, '2026-12-02 16:36:33');

-- --------------------------------------------------------

--
-- Table structure for table `approval_workflow_steps`
--

CREATE TABLE `approval_workflow_steps` (
  `id` int(10) UNSIGNED NOT NULL,
  `workflow_id` int(10) UNSIGNED NOT NULL,
  `step_order` int(11) NOT NULL,
  `approver_position_id` int(10) UNSIGNED NOT NULL,
  `action_type` enum('APPROVE','NOTIFY') NOT NULL DEFAULT 'APPROVE'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `approval_workflow_steps`
--

INSERT INTO `approval_workflow_steps` (`id`, `workflow_id`, `step_order`, `approver_position_id`, `action_type`) VALUES
(1, 1, 1, 5, 'APPROVE'),
(2, 1, 2, 4, 'APPROVE'),
(3, 1, 3, 3, 'APPROVE'),
(4, 1, 4, 2, 'APPROVE'),
(5, 1, 5, 8, 'NOTIFY'),
(22, 10, 1, 1, 'APPROVE'),
(23, 10, 2, 8, 'NOTIFY'),
(32, 2, 1, 4, 'APPROVE'),
(33, 2, 2, 5, 'APPROVE'),
(34, 2, 3, 2, 'APPROVE'),
(35, 2, 4, 8, 'NOTIFY'),
(36, 3, 1, 5, 'APPROVE'),
(37, 3, 2, 4, 'APPROVE'),
(38, 3, 3, 3, 'APPROVE'),
(39, 3, 4, 2, 'APPROVE'),
(40, 3, 5, 8, 'NOTIFY'),
(41, 6, 1, 3, 'APPROVE'),
(42, 6, 2, 2, 'APPROVE'),
(43, 6, 3, 8, 'NOTIFY'),
(44, 7, 1, 3, 'APPROVE'),
(45, 7, 2, 2, 'APPROVE'),
(46, 7, 3, 8, 'NOTIFY'),
(47, 9, 1, 3, 'APPROVE'),
(48, 9, 2, 2, 'APPROVE'),
(49, 9, 3, 8, 'NOTIFY'),
(50, 8, 1, 3, 'APPROVE'),
(51, 8, 2, 2, 'APPROVE'),
(52, 8, 3, 7, 'NOTIFY');

-- --------------------------------------------------------

--
-- Table structure for table `attendance`
--

CREATE TABLE `attendance` (
  `id` int(10) UNSIGNED NOT NULL,
  `user_id` int(10) UNSIGNED NOT NULL,
  `work_date` date NOT NULL,
  `check_in` datetime DEFAULT NULL,
  `check_out` datetime DEFAULT NULL,
  `late_minutes` int(11) NOT NULL DEFAULT 0,
  `early_minutes` int(11) NOT NULL DEFAULT 0,
  `note` varchar(255) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `call_members`
--

CREATE TABLE `call_members` (
  `room_id` int(10) UNSIGNED NOT NULL,
  `user_id` int(10) UNSIGNED NOT NULL,
  `mode` varchar(10) NOT NULL DEFAULT 'video',
  `joined_at` datetime NOT NULL,
  `last_ping` datetime NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `call_signals`
--

CREATE TABLE `call_signals` (
  `id` int(10) UNSIGNED NOT NULL,
  `room_id` int(10) UNSIGNED NOT NULL,
  `from_user` int(10) UNSIGNED NOT NULL,
  `to_user` int(10) UNSIGNED NOT NULL,
  `type` varchar(10) NOT NULL,
  `payload` mediumtext NOT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `certificates`
--

CREATE TABLE `certificates` (
  `id` int(10) UNSIGNED NOT NULL,
  `user_id` int(10) UNSIGNED NOT NULL,
  `course_id` int(10) UNSIGNED NOT NULL,
  `code` varchar(20) NOT NULL,
  `issued_at` datetime NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `chat_members`
--

CREATE TABLE `chat_members` (
  `id` int(10) UNSIGNED NOT NULL,
  `room_id` int(10) UNSIGNED NOT NULL,
  `user_id` int(10) UNSIGNED NOT NULL,
  `last_read_id` int(10) UNSIGNED NOT NULL DEFAULT 0,
  `joined_at` datetime NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `chat_members`
--

INSERT INTO `chat_members` (`id`, `room_id`, `user_id`, `last_read_id`, `joined_at`) VALUES
(1, 1, 20, 0, '2026-12-04 07:37:12'),
(2, 1, 21, 0, '2026-12-04 07:37:12'),
(3, 1, 7, 0, '2026-12-04 07:37:12'),
(4, 1, 8, 0, '2026-12-04 07:37:12'),
(5, 2, 20, 0, '2026-12-04 07:37:12');

-- --------------------------------------------------------

--
-- Table structure for table `chat_rooms`
--

CREATE TABLE `chat_rooms` (
  `id` int(10) UNSIGNED NOT NULL,
  `name` varchar(150) DEFAULT NULL,
  `type` enum('private','group','course') NOT NULL DEFAULT 'private',
  `course_id` int(10) UNSIGNED DEFAULT NULL,
  `created_by` int(10) UNSIGNED NOT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `chat_rooms`
--

INSERT INTO `chat_rooms` (`id`, `name`, `type`, `course_id`, `created_by`, `created_at`) VALUES
(1, 'Lớp: Lập trình PHP cơ bản', 'course', 1, 20, '2026-12-04 07:37:12'),
(2, 'Lớp: HTML & CSS từ A-Z', 'course', 2, 20, '2026-12-04 07:37:12');

-- --------------------------------------------------------

--
-- Table structure for table `courses`
--

CREATE TABLE `courses` (
  `id` int(10) UNSIGNED NOT NULL,
  `title` varchar(200) NOT NULL,
  `description` text DEFAULT NULL,
  `teacher_id` int(10) UNSIGNED NOT NULL,
  `thumbnail` varchar(255) DEFAULT NULL,
  `status` enum('draft','published') NOT NULL DEFAULT 'draft',
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime DEFAULT NULL ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `courses`
--

INSERT INTO `courses` (`id`, `title`, `description`, `teacher_id`, `thumbnail`, `status`, `created_at`, `updated_at`) VALUES
(1, 'Lập trình PHP cơ bản', 'Khóa học nhập môn PHP & MySQL dành cho người mới bắt đầu.', 20, NULL, 'published', '2026-12-04 07:37:12', NULL),
(2, 'HTML & CSS từ A-Z', 'Xây dựng giao diện web chuẩn, responsive.', 20, NULL, 'published', '2026-12-04 07:37:12', NULL);

-- --------------------------------------------------------

--
-- Table structure for table `departments`
--

CREATE TABLE `departments` (
  `id` int(10) UNSIGNED NOT NULL,
  `name` varchar(120) NOT NULL,
  `parent_id` int(10) UNSIGNED DEFAULT NULL,
  `extra_leave_days` decimal(4,1) NOT NULL DEFAULT 0.0 COMMENT 'Số ngày phép năm thêm (độc hại) mỗi năm'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `departments`
--

INSERT INTO `departments` (`id`, `name`, `parent_id`, `extra_leave_days`) VALUES
(1, 'Ban Giám đốc', NULL, 0.0),
(2, 'Phòng Nhân sự', NULL, 0.0),
(3, 'Khối Sản xuất', NULL, 0.0),
(4, 'Chuyền 1', 3, 0.0),
(5, 'Khối Văn phòng', NULL, 0.0),
(6, 'Admin', NULL, 0.0);

-- --------------------------------------------------------

--
-- Table structure for table `enrollments`
--

CREATE TABLE `enrollments` (
  `id` int(10) UNSIGNED NOT NULL,
  `user_id` int(10) UNSIGNED NOT NULL,
  `course_id` int(10) UNSIGNED NOT NULL,
  `enrolled_at` datetime NOT NULL DEFAULT current_timestamp(),
  `progress` tinyint(3) UNSIGNED NOT NULL DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `enrollments`
--

INSERT INTO `enrollments` (`id`, `user_id`, `course_id`, `enrolled_at`, `progress`) VALUES
(1, 21, 1, '2026-12-04 07:37:12', 0),
(2, 7, 1, '2026-12-04 07:37:12', 0),
(3, 8, 1, '2026-12-04 07:37:12', 0);

-- --------------------------------------------------------

--
-- Table structure for table `forum_comments`
--

CREATE TABLE `forum_comments` (
  `id` int(10) UNSIGNED NOT NULL,
  `post_id` int(10) UNSIGNED NOT NULL,
  `user_id` int(10) UNSIGNED NOT NULL,
  `content` text NOT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `forum_posts`
--

CREATE TABLE `forum_posts` (
  `id` int(10) UNSIGNED NOT NULL,
  `course_id` int(10) UNSIGNED NOT NULL,
  `user_id` int(10) UNSIGNED NOT NULL,
  `title` varchar(255) NOT NULL,
  `content` text NOT NULL,
  `is_pinned` tinyint(1) NOT NULL DEFAULT 0,
  `created_at` datetime NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `forum_posts`
--

INSERT INTO `forum_posts` (`id`, `course_id`, `user_id`, `title`, `content`, `is_pinned`, `created_at`) VALUES
(1, 1, 20, 'Nội quy diễn đàn', 'Các bạn đặt câu hỏi rõ ràng, kèm đoạn code nếu có lỗi nhé.', 0, '2026-12-04 07:37:12');

-- --------------------------------------------------------

--
-- Table structure for table `leave_requests`
--

CREATE TABLE `leave_requests` (
  `id` int(10) UNSIGNED NOT NULL,
  `user_id` int(10) UNSIGNED NOT NULL,
  `leave_type_id` int(10) UNSIGNED NOT NULL,
  `from_date` date NOT NULL,
  `to_date` date NOT NULL,
  `days` decimal(4,1) NOT NULL DEFAULT 1.0,
  `reason` text DEFAULT NULL,
  `handover` text DEFAULT NULL,
  `status` enum('PENDING','APPROVED','REJECTED','CANCELLED') NOT NULL DEFAULT 'PENDING',
  `workflow_id` int(10) UNSIGNED DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `finished_at` datetime DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `leave_types`
--

CREATE TABLE `leave_types` (
  `id` int(10) UNSIGNED NOT NULL,
  `name` varchar(80) NOT NULL,
  `is_paid` tinyint(1) NOT NULL DEFAULT 1,
  `quota_days` decimal(5,1) NOT NULL DEFAULT 0.0,
  `is_active` tinyint(1) NOT NULL DEFAULT 1
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `leave_types`
--

INSERT INTO `leave_types` (`id`, `name`, `is_paid`, `quota_days`, `is_active`) VALUES
(1, 'Phép năm', 1, 12.0, 1),
(2, 'Nghỉ không lương', 0, 0.0, 1),
(3, 'Nghỉ ốm', 1, 30.0, 1),
(4, 'Nghỉ chế độ (cưới, tang...)', 1, 0.0, 1);

-- --------------------------------------------------------

--
-- Table structure for table `lessons`
--

CREATE TABLE `lessons` (
  `id` int(10) UNSIGNED NOT NULL,
  `course_id` int(10) UNSIGNED NOT NULL,
  `title` varchar(200) NOT NULL,
  `content` mediumtext DEFAULT NULL,
  `video_url` varchar(500) DEFAULT NULL,
  `file_url` varchar(500) DEFAULT NULL,
  `order_num` int(11) NOT NULL DEFAULT 0,
  `duration` int(11) NOT NULL DEFAULT 0,
  `created_at` datetime NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `lessons`
--

INSERT INTO `lessons` (`id`, `course_id`, `title`, `content`, `video_url`, `file_url`, `order_num`, `duration`, `created_at`) VALUES
(1, 1, 'Giới thiệu PHP', '<p>PHP là ngôn ngữ kịch bản phía máy chủ...</p>', 'https://www.youtube.com/watch?v=OK_JCtrrv-c', NULL, 1, 15, '2026-12-04 07:37:12'),
(2, 1, 'Biến và kiểu dữ liệu', '<p>Biến trong PHP bắt đầu bằng dấu <code>$</code>.</p>', NULL, NULL, 2, 20, '2026-12-04 07:37:12'),
(3, 1, 'Kết nối MySQL bằng PDO', '<p>PDO giúp kết nối an toàn với prepared statements.</p>', NULL, NULL, 3, 25, '2026-12-04 07:37:12'),
(4, 2, 'Cấu trúc trang HTML', '<p>Mỗi trang HTML gồm &lt;head&gt; và &lt;body&gt;.</p>', NULL, NULL, 1, 10, '2026-12-04 07:37:12');

-- --------------------------------------------------------

--
-- Table structure for table `lesson_progress`
--

CREATE TABLE `lesson_progress` (
  `id` int(10) UNSIGNED NOT NULL,
  `user_id` int(10) UNSIGNED NOT NULL,
  `lesson_id` int(10) UNSIGNED NOT NULL,
  `is_completed` tinyint(1) NOT NULL DEFAULT 0,
  `completed_at` datetime DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `live_sessions`
--

CREATE TABLE `live_sessions` (
  `id` int(10) UNSIGNED NOT NULL,
  `course_id` int(10) UNSIGNED NOT NULL,
  `title` varchar(200) NOT NULL,
  `description` text DEFAULT NULL,
  `platform` varchar(10) NOT NULL DEFAULT 'meet',
  `join_url` varchar(500) DEFAULT NULL,
  `start_at` datetime NOT NULL,
  `end_at` datetime NOT NULL,
  `send_email` tinyint(1) NOT NULL DEFAULT 0,
  `created_by` int(10) UNSIGNED NOT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `messages`
--

CREATE TABLE `messages` (
  `id` int(10) UNSIGNED NOT NULL,
  `room_id` int(10) UNSIGNED NOT NULL,
  `user_id` int(10) UNSIGNED NOT NULL,
  `message` text DEFAULT NULL,
  `file_url` varchar(500) DEFAULT NULL,
  `file_name` varchar(255) DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `messages`
--

INSERT INTO `messages` (`id`, `room_id`, `user_id`, `message`, `file_url`, `file_name`, `created_at`) VALUES
(1, 1, 20, 'Chào cả lớp! Có thắc mắc gì cứ hỏi ở đây nhé.', NULL, NULL, '2026-12-04 07:37:12'),
(2, 1, 21, 'Dạ em chào thầy ạ.', NULL, NULL, '2026-12-04 07:37:12');

-- --------------------------------------------------------

--
-- Table structure for table `notifications`
--

CREATE TABLE `notifications` (
  `id` int(10) UNSIGNED NOT NULL,
  `user_id` int(10) UNSIGNED NOT NULL,
  `title` varchar(255) NOT NULL,
  `link` varchar(255) DEFAULT NULL,
  `type` varchar(20) NOT NULL DEFAULT 'info',
  `is_read` tinyint(1) NOT NULL DEFAULT 0,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `dedupe_key` varchar(60) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `notifications`
--

INSERT INTO `notifications` (`id`, `user_id`, `title`, `link`, `type`, `is_read`, `created_at`, `dedupe_key`) VALUES
(1, 11, 'Mật khẩu của bạn đã được đặt lại về mặc định. Hãy đổi mật khẩu mới.', '/hrm/profile.php?tab=password', 'info', 0, '2026-12-02 17:00:22', NULL);

-- --------------------------------------------------------

--
-- Table structure for table `options`
--

CREATE TABLE `options` (
  `id` int(10) UNSIGNED NOT NULL,
  `question_id` int(10) UNSIGNED NOT NULL,
  `option_text` varchar(500) NOT NULL,
  `is_correct` tinyint(1) NOT NULL DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `options`
--

INSERT INTO `options` (`id`, `question_id`, `option_text`, `is_correct`) VALUES
(1, 1, '$', 1),
(2, 1, '@', 0),
(3, 1, '#', 0),
(4, 1, '&', 0),
(5, 2, 'md5()', 0),
(6, 2, 'password_hash()', 1),
(7, 2, 'sha1()', 0),
(8, 2, 'base64_encode()', 0);

-- --------------------------------------------------------

--
-- Table structure for table `overtime_requests`
--

CREATE TABLE `overtime_requests` (
  `id` int(10) UNSIGNED NOT NULL,
  `user_id` int(10) UNSIGNED NOT NULL,
  `ot_date` date NOT NULL,
  `start_time` time NOT NULL,
  `end_time` time NOT NULL,
  `hours` decimal(4,2) NOT NULL DEFAULT 0.00,
  `reason` text DEFAULT NULL,
  `status` enum('PENDING','APPROVED','REJECTED','CANCELLED') NOT NULL DEFAULT 'PENDING',
  `workflow_id` int(10) UNSIGNED DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `finished_at` datetime DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `point_log`
--

CREATE TABLE `point_log` (
  `id` int(10) UNSIGNED NOT NULL,
  `user_id` int(10) UNSIGNED NOT NULL,
  `points` int(11) NOT NULL,
  `reason` varchar(20) NOT NULL,
  `ref_id` int(10) UNSIGNED NOT NULL DEFAULT 0,
  `created_at` datetime NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `positions`
--

CREATE TABLE `positions` (
  `id` int(10) UNSIGNED NOT NULL,
  `code` varchar(30) NOT NULL,
  `name` varchar(120) NOT NULL,
  `level` int(11) NOT NULL DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `positions`
--

INSERT INTO `positions` (`id`, `code`, `name`, `level`) VALUES
(1, 'GD', 'Giám đốc', 100),
(2, 'TP', 'Trưởng phòng', 60),
(3, 'QLN', 'Quản lý nhóm', 50),
(4, 'LD', 'Leader', 40),
(5, 'SLD', 'Sub-Leader', 30),
(6, 'CN', 'Công nhân', 10),
(7, 'NVVP', 'Nhân viên văn phòng', 20),
(8, 'CVNS', 'Chuyên viên Nhân sự', 45),
(10, 'AD', 'Admin', 90);

-- --------------------------------------------------------

--
-- Table structure for table `questions`
--

CREATE TABLE `questions` (
  `id` int(10) UNSIGNED NOT NULL,
  `quiz_id` int(10) UNSIGNED NOT NULL,
  `question_text` text NOT NULL,
  `type` enum('multiple_choice','essay') NOT NULL DEFAULT 'multiple_choice',
  `score` decimal(6,2) NOT NULL DEFAULT 1.00,
  `order_num` int(11) NOT NULL DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `questions`
--

INSERT INTO `questions` (`id`, `quiz_id`, `question_text`, `type`, `score`, `order_num`) VALUES
(1, 1, 'Biến trong PHP bắt đầu bằng ký tự nào?', 'multiple_choice', 1.00, 1),
(2, 1, 'Hàm nào dùng để mã hóa mật khẩu an toàn?', 'multiple_choice', 1.00, 2),
(3, 1, 'Trình bày ngắn gọn SQL Injection là gì và cách phòng tránh.', 'essay', 2.00, 3);

-- --------------------------------------------------------

--
-- Table structure for table `quizzes`
--

CREATE TABLE `quizzes` (
  `id` int(10) UNSIGNED NOT NULL,
  `course_id` int(10) UNSIGNED NOT NULL,
  `title` varchar(200) NOT NULL,
  `description` text DEFAULT NULL,
  `time_limit` int(11) NOT NULL DEFAULT 0,
  `max_attempts` int(11) NOT NULL DEFAULT 1,
  `due_at` datetime DEFAULT NULL,
  `total_score` decimal(6,2) NOT NULL DEFAULT 0.00,
  `created_by` int(10) UNSIGNED NOT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `quizzes`
--

INSERT INTO `quizzes` (`id`, `course_id`, `title`, `description`, `time_limit`, `max_attempts`, `due_at`, `total_score`, `created_by`, `created_at`) VALUES
(1, 1, 'Kiểm tra chương 1', NULL, 10, 1, NULL, 4.00, 20, '2026-12-04 07:37:12');

-- --------------------------------------------------------

--
-- Table structure for table `quiz_attempts`
--

CREATE TABLE `quiz_attempts` (
  `id` int(10) UNSIGNED NOT NULL,
  `user_id` int(10) UNSIGNED NOT NULL,
  `quiz_id` int(10) UNSIGNED NOT NULL,
  `score` decimal(6,2) DEFAULT NULL,
  `status` enum('in_progress','submitted','graded') NOT NULL DEFAULT 'in_progress',
  `started_at` datetime NOT NULL DEFAULT current_timestamp(),
  `finished_at` datetime DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `quiz_audience`
--

CREATE TABLE `quiz_audience` (
  `quiz_id` int(10) UNSIGNED NOT NULL,
  `user_id` int(10) UNSIGNED NOT NULL,
  `added_by` int(10) UNSIGNED DEFAULT NULL,
  `added_at` datetime NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `request_approval_logs`
--

CREATE TABLE `request_approval_logs` (
  `id` int(10) UNSIGNED NOT NULL,
  `request_type` varchar(20) NOT NULL,
  `request_id` int(10) UNSIGNED NOT NULL,
  `step_order` int(11) NOT NULL,
  `approver_position_id` int(10) UNSIGNED DEFAULT NULL,
  `approver_id` int(10) UNSIGNED NOT NULL,
  `action_type` enum('APPROVE','NOTIFY') NOT NULL DEFAULT 'APPROVE',
  `status` enum('WAITING','PENDING','APPROVED','REJECTED','NOTIFIED','SKIPPED','CANCELLED') NOT NULL DEFAULT 'WAITING',
  `comment` text DEFAULT NULL,
  `approved_at` datetime DEFAULT NULL,
  `acted_by` int(10) UNSIGNED DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `schedule_batch_requests`
--

CREATE TABLE `schedule_batch_requests` (
  `id` int(10) UNSIGNED NOT NULL,
  `user_id` int(10) UNSIGNED NOT NULL,
  `department_id` int(10) UNSIGNED DEFAULT NULL,
  `title` varchar(255) NOT NULL,
  `employee_count` int(11) NOT NULL DEFAULT 0,
  `change_count` int(11) NOT NULL DEFAULT 0,
  `changes_json` longtext NOT NULL,
  `status` enum('PENDING','APPROVED','REJECTED','CANCELLED') NOT NULL DEFAULT 'PENDING',
  `workflow_id` int(10) UNSIGNED DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `finished_at` datetime DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `schedule_permissions`
--

CREATE TABLE `schedule_permissions` (
  `id` int(10) UNSIGNED NOT NULL,
  `user_id` int(10) UNSIGNED NOT NULL,
  `department_id` int(10) UNSIGNED NOT NULL,
  `granted_by` int(10) UNSIGNED DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `schedule_permissions`
--

INSERT INTO `schedule_permissions` (`id`, `user_id`, `department_id`, `granted_by`, `created_at`) VALUES
(1, 5, 4, 1, '2026-12-02 16:30:19');

-- --------------------------------------------------------

--
-- Table structure for table `settings`
--

CREATE TABLE `settings` (
  `k` varchar(50) NOT NULL,
  `v` varchar(255) NOT NULL DEFAULT ''
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `settings`
--

INSERT INTO `settings` (`k`, `v`) VALUES
('allow_register', '0'),
('allow_self_enroll', '0'),
('el_allow_register', '0'),
('el_allow_self_enroll', '0'),
('el_enable_certificate', '1'),
('el_enable_chat', '1'),
('el_enable_forum', '1'),
('el_enable_gamify', '1'),
('el_enable_live', '1'),
('el_enable_quiz', '1'),
('el_enable_survey', '1'),
('hrm_enable_approval', '1'),
('hrm_enable_attendance', '1'),
('hrm_enable_leave', '1'),
('hrm_enable_overtime', '1'),
('hrm_enable_shift', '1'),
('schema_version', '11');

-- --------------------------------------------------------

--
-- Table structure for table `shifts`
--

CREATE TABLE `shifts` (
  `id` int(10) UNSIGNED NOT NULL,
  `name` varchar(80) NOT NULL,
  `start_time` time NOT NULL,
  `end_time` time NOT NULL,
  `break_minutes` int(11) NOT NULL DEFAULT 60,
  `grace_minutes` int(11) NOT NULL DEFAULT 5,
  `min_staff` int(11) NOT NULL DEFAULT 0,
  `max_staff` int(11) NOT NULL DEFAULT 0,
  `color` varchar(9) NOT NULL DEFAULT '#0d6efd',
  `is_active` tinyint(1) NOT NULL DEFAULT 1
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `shifts`
--

INSERT INTO `shifts` (`id`, `name`, `start_time`, `end_time`, `break_minutes`, `grace_minutes`, `min_staff`, `max_staff`, `color`, `is_active`) VALUES
(1, 'Ca hành chính', '08:00:00', '17:00:00', 60, 5, 0, 4, '#0d6efd', 1),
(2, 'Ca sáng', '06:00:00', '14:00:00', 30, 5, 0, 4, '#198754', 1),
(3, 'Ca chiều', '14:00:00', '22:00:00', 30, 5, 0, 4, '#fd7e14', 1),
(4, 'Ca đêm', '22:00:00', '06:00:00', 30, 5, 0, 4, '#6f42c1', 1),
(5, 'Ca hành chính 1', '08:00:00', '16:30:00', 60, 5, 0, 0, '#f73b3b', 1);

-- --------------------------------------------------------

--
-- Table structure for table `shift_requests`
--

CREATE TABLE `shift_requests` (
  `id` int(10) UNSIGNED NOT NULL,
  `user_id` int(10) UNSIGNED NOT NULL,
  `kind` enum('REGISTER','CHANGE') NOT NULL DEFAULT 'REGISTER',
  `work_date` date NOT NULL,
  `shift_id` int(10) UNSIGNED NOT NULL,
  `old_shift_id` int(10) UNSIGNED DEFAULT NULL,
  `reason` text DEFAULT NULL,
  `is_manual` tinyint(1) NOT NULL DEFAULT 0,
  `created_by` int(10) UNSIGNED DEFAULT NULL,
  `status` enum('PENDING','APPROVED','REJECTED','CANCELLED') NOT NULL DEFAULT 'PENDING',
  `workflow_id` int(10) UNSIGNED DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `finished_at` datetime DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `study_days`
--

CREATE TABLE `study_days` (
  `user_id` int(10) UNSIGNED NOT NULL,
  `study_date` date NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `surveys`
--

CREATE TABLE `surveys` (
  `id` int(10) UNSIGNED NOT NULL,
  `course_id` int(10) UNSIGNED DEFAULT NULL,
  `scope` varchar(10) NOT NULL DEFAULT 'all',
  `title` varchar(200) NOT NULL,
  `description` text DEFAULT NULL,
  `created_by` int(10) UNSIGNED NOT NULL,
  `start_date` datetime DEFAULT NULL,
  `end_date` datetime DEFAULT NULL,
  `is_anonymous` tinyint(1) NOT NULL DEFAULT 0,
  `is_published` tinyint(1) NOT NULL DEFAULT 1,
  `notified_at` datetime DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `surveys`
--

INSERT INTO `surveys` (`id`, `course_id`, `scope`, `title`, `description`, `created_by`, `start_date`, `end_date`, `is_anonymous`, `is_published`, `notified_at`, `created_at`) VALUES
(1, 1, 'all', 'Đánh giá khóa học PHP', 'Giúp giảng viên cải thiện chất lượng khóa học.', 20, NULL, NULL, 0, 1, NULL, '2026-12-04 07:37:12');

-- --------------------------------------------------------

--
-- Table structure for table `survey_answers`
--

CREATE TABLE `survey_answers` (
  `id` int(10) UNSIGNED NOT NULL,
  `response_id` int(10) UNSIGNED NOT NULL,
  `question_id` int(10) UNSIGNED NOT NULL,
  `option_id` int(10) UNSIGNED DEFAULT NULL,
  `answer_text` text DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `survey_departments`
--

CREATE TABLE `survey_departments` (
  `survey_id` int(10) UNSIGNED NOT NULL,
  `department_id` int(10) UNSIGNED NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `survey_options`
--

CREATE TABLE `survey_options` (
  `id` int(10) UNSIGNED NOT NULL,
  `question_id` int(10) UNSIGNED NOT NULL,
  `option_text` varchar(500) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `survey_options`
--

INSERT INTO `survey_options` (`id`, `question_id`, `option_text`) VALUES
(1, 1, 'Rất tốt'),
(2, 1, 'Tốt'),
(3, 1, 'Bình thường'),
(4, 1, 'Chưa tốt'),
(5, 2, 'OOP trong PHP'),
(6, 2, 'Laravel'),
(7, 2, 'REST API'),
(8, 2, 'Bảo mật web');

-- --------------------------------------------------------

--
-- Table structure for table `survey_questions`
--

CREATE TABLE `survey_questions` (
  `id` int(10) UNSIGNED NOT NULL,
  `survey_id` int(10) UNSIGNED NOT NULL,
  `question_text` text NOT NULL,
  `type` varchar(20) NOT NULL DEFAULT 'radio',
  `order_num` int(11) NOT NULL DEFAULT 0,
  `settings` text DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `survey_questions`
--

INSERT INTO `survey_questions` (`id`, `survey_id`, `question_text`, `type`, `order_num`, `settings`) VALUES
(1, 1, 'Bạn đánh giá chất lượng bài giảng thế nào?', 'radio', 1, NULL),
(2, 1, 'Bạn muốn học thêm chủ đề nào?', 'checkbox', 2, NULL),
(3, 1, 'Góp ý khác', 'text', 3, NULL);

-- --------------------------------------------------------

--
-- Table structure for table `survey_responses`
--

CREATE TABLE `survey_responses` (
  `id` int(10) UNSIGNED NOT NULL,
  `survey_id` int(10) UNSIGNED NOT NULL,
  `user_id` int(10) UNSIGNED NOT NULL,
  `submitted_at` datetime NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `users`
--

CREATE TABLE `users` (
  `id` int(10) UNSIGNED NOT NULL,
  `employee_code` varchar(20) NOT NULL,
  `username` varchar(50) NOT NULL,
  `email` varchar(120) NOT NULL,
  `password` varchar(255) NOT NULL,
  `full_name` varchar(120) NOT NULL,
  `role` enum('admin','hr','teacher','employee','student') NOT NULL DEFAULT 'employee',
  `department_id` int(10) UNSIGNED DEFAULT NULL,
  `position_id` int(10) UNSIGNED DEFAULT NULL,
  `manager_id` int(10) UNSIGNED DEFAULT NULL,
  `phone` varchar(30) DEFAULT NULL,
  `birth_date` date DEFAULT NULL,
  `hire_date` date DEFAULT NULL,
  `avatar` varchar(255) DEFAULT NULL,
  `status` enum('active','blocked','resigned') NOT NULL DEFAULT 'active',
  `must_change_pw` tinyint(1) NOT NULL DEFAULT 0,
  `last_seen` datetime DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `gender` enum('male','female','other') DEFAULT NULL COMMENT 'Giới tính',
  `id_number` varchar(20) DEFAULT NULL COMMENT 'CCCD/CMND',
  `id_issue_date` date DEFAULT NULL COMMENT 'Ngày cấp CCCD',
  `id_issue_place` varchar(150) DEFAULT NULL COMMENT 'Nơi cấp CCCD',
  `address_current` varchar(255) DEFAULT NULL COMMENT 'Địa chỉ cư trú',
  `address_permanent` varchar(255) DEFAULT NULL COMMENT 'Địa chỉ thường trú',
  `nationality` varchar(60) DEFAULT NULL COMMENT 'Quốc tịch',
  `ethnicity` varchar(60) DEFAULT NULL COMMENT 'Dân tộc',
  `marital_status` enum('single','married','divorced','widowed') DEFAULT NULL COMMENT 'Tình trạng hôn nhân',
  `tax_code` varchar(20) DEFAULT NULL COMMENT 'Mã số thuế TNCN',
  `social_insurance_no` varchar(30) DEFAULT NULL COMMENT 'Số sổ BHXH',
  `bank_account` varchar(40) DEFAULT NULL COMMENT 'Số tài khoản ngân hàng',
  `bank_name` varchar(120) DEFAULT NULL COMMENT 'Ngân hàng',
  `emergency_name` varchar(120) DEFAULT NULL COMMENT 'Người liên hệ khẩn cấp',
  `emergency_phone` varchar(30) DEFAULT NULL COMMENT 'SĐT liên hệ khẩn cấp',
  `education_level` varchar(80) DEFAULT NULL COMMENT 'Trình độ học vấn',
  `contract_type` varchar(60) DEFAULT NULL COMMENT 'Loại hợp đồng',
  `contract_start` date DEFAULT NULL COMMENT 'Ngày bắt đầu HĐLĐ',
  `contract_end` date DEFAULT NULL COMMENT 'Ngày kết thúc HĐLĐ',
  `resign_date` date DEFAULT NULL COMMENT 'Ngày nghỉ việc',
  `note` text DEFAULT NULL COMMENT 'Ghi chú HR'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `users`
--

INSERT INTO `users` (`id`, `employee_code`, `username`, `email`, `password`, `full_name`, `role`, `department_id`, `position_id`, `manager_id`, `phone`, `birth_date`, `hire_date`, `avatar`, `status`, `must_change_pw`, `last_seen`, `created_at`, `gender`, `id_number`, `id_issue_date`, `id_issue_place`, `address_current`, `address_permanent`, `nationality`, `ethnicity`, `marital_status`, `tax_code`, `social_insurance_no`, `bank_account`, `bank_name`, `emergency_name`, `emergency_phone`, `education_level`, `contract_type`, `contract_start`, `contract_end`, `resign_date`, `note`) VALUES
(1, 'NV001', 'admin', 'admin@hrm.local', '$2y$12$MAkU7FoEFQodAXVsFgUyOeXgDn06.kjfk3U8kjQvfs3WhQCi2WoHS', 'Admin', 'admin', 6, 10, NULL, '0900000001', NULL, '2020-01-01', NULL, 'active', 0, '2026-12-05 08:29:08', '2026-12-02 16:30:18', NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL),
(2, 'NV002', 'hr1', 'hr1@hrm.local', '$2y$10$obDA1ejmK4mzF1KymZokxurmI8lTGuVtytXYc1PEQnkFUNMsOJhP.', 'Lê Thị Nhân Sự', 'hr', 2, 8, 1, '0900000002', NULL, '2021-03-01', NULL, 'active', 0, NULL, '2026-12-02 16:30:18', NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL),
(3, 'NV003', 'tp_sx', 'tpsx@hrm.local', '$2y$10$obDA1ejmK4mzF1KymZokxurmI8lTGuVtytXYc1PEQnkFUNMsOJhP.', 'Nguyễn Văn Trưởng Phòng SX', 'employee', 3, 2, 1, '0900000003', NULL, '2019-06-01', NULL, 'active', 0, NULL, '2026-12-02 16:30:18', NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL),
(4, 'NV004', 'ql_sx', 'qlsx@hrm.local', '$2y$10$obDA1ejmK4mzF1KymZokxurmI8lTGuVtytXYc1PEQnkFUNMsOJhP.', 'Trần Quản Lý Nhóm', 'employee', 3, 3, 3, '0900000004', NULL, '2020-02-01', NULL, 'active', 0, '2026-12-05 08:29:31', '2026-12-02 16:30:18', NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL),
(5, 'NV005', 'leader1', 'leader1@hrm.local', '$2y$10$obDA1ejmK4mzF1KymZokxurmI8lTGuVtytXYc1PEQnkFUNMsOJhP.', 'Phạm Leader Một', 'employee', 4, 4, 4, '0900000005', NULL, '2021-05-01', NULL, 'active', 0, '2026-12-04 14:40:16', '2026-12-02 16:30:18', NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL),
(6, 'NV006', 'sub1', 'sub1@hrm.local', '$2y$10$obDA1ejmK4mzF1KymZokxurmI8lTGuVtytXYc1PEQnkFUNMsOJhP.', 'Hoàng Sub Leader', 'employee', 4, 5, 5, '0900000006', NULL, '2022-01-10', NULL, 'active', 0, NULL, '2026-12-02 16:30:18', NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL),
(7, 'NV007', 'cn1', 'cn1@hrm.local', '$2y$10$obDA1ejmK4mzF1KymZokxurmI8lTGuVtytXYc1PEQnkFUNMsOJhP.', 'Vũ Công Nhân Một', 'employee', 4, 6, 6, '0900000007', NULL, '2023-04-01', NULL, 'active', 0, NULL, '2026-12-02 16:30:18', NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL),
(8, 'NV008', 'cn2', 'cn2@hrm.local', '$2y$10$obDA1ejmK4mzF1KymZokxurmI8lTGuVtytXYc1PEQnkFUNMsOJhP.', 'Đặng Công Nhân Hai', 'employee', 4, 6, 6, '0900000008', NULL, '2023-07-15', NULL, 'active', 0, NULL, '2026-12-02 16:30:18', NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL),
(9, 'NV009', 'tp_vp', 'tpvp@hrm.local', '$2y$10$obDA1ejmK4mzF1KymZokxurmI8lTGuVtytXYc1PEQnkFUNMsOJhP.', 'Bùi Trưởng Phòng VP', 'employee', 5, 2, 1, '0900000009', NULL, '2019-09-01', NULL, 'active', 0, NULL, '2026-12-02 16:30:18', NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL),
(10, 'NV010', 'nv1', 'nv1@hrm.local', '$2y$10$obDA1ejmK4mzF1KymZokxurmI8lTGuVtytXYc1PEQnkFUNMsOJhP.', 'Ngô Nhân Viên VP', 'employee', 5, 7, 9, '0900000010', NULL, '2022-08-01', NULL, 'active', 0, NULL, '2026-12-02 16:30:18', NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL),
(11, 'NV011', 'gd', 'gd@hrm.local', '$2y$12$NHqDl3V3qP7xNhbBAkgGx.YMX7f/XRWf3bgczuChHWP/9VAmxBw6i', 'Giám đốc', 'admin', 1, 1, NULL, '0900000001', '1999-12-01', '2026-12-02', NULL, 'active', 0, '2026-12-04 14:45:01', '2026-12-02 16:58:00', NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL),
(20, 'NV020', 'teacher', 'teacher@hrm.local', '$2y$10$jnJm071ylsRsTOVkJ2lwoOV36oYj8lwMdJap3TCvtPM5Et9bHR6oa', 'Nguyễn Văn Giảng', 'teacher', 5, 7, NULL, NULL, NULL, NULL, NULL, 'active', 0, NULL, '2026-12-04 07:37:12', NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL),
(21, 'NV021', 'student', 'student@hrm.local', '$2y$10$jnJm071ylsRsTOVkJ2lwoOV36oYj8lwMdJap3TCvtPM5Et9bHR6oa', 'Trần Thị Học', 'student', 5, 7, NULL, NULL, NULL, NULL, NULL, 'active', 0, NULL, '2026-12-04 07:37:12', NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL);

-- --------------------------------------------------------

--
-- Table structure for table `user_badges`
--

CREATE TABLE `user_badges` (
  `user_id` int(10) UNSIGNED NOT NULL,
  `badge_code` varchar(30) NOT NULL,
  `earned_at` datetime NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `work_schedules`
--

CREATE TABLE `work_schedules` (
  `id` int(10) UNSIGNED NOT NULL,
  `user_id` int(10) UNSIGNED NOT NULL,
  `work_date` date NOT NULL,
  `shift_id` int(10) UNSIGNED NOT NULL,
  `source` enum('manual','request','hr_adjust','import') NOT NULL DEFAULT 'manual'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `work_schedules`
--

INSERT INTO `work_schedules` (`id`, `user_id`, `work_date`, `shift_id`, `source`) VALUES
(1, 7, '2026-12-02', 2, 'manual'),
(2, 8, '2026-12-02', 2, 'manual'),
(3, 5, '2026-12-02', 2, 'manual'),
(4, 6, '2026-12-02', 2, 'manual'),
(5, 7, '2026-12-03', 2, 'manual'),
(6, 8, '2026-12-03', 2, 'manual'),
(7, 5, '2026-12-03', 2, 'manual'),
(8, 6, '2026-12-03', 2, 'manual'),
(9, 7, '2026-12-04', 2, 'manual'),
(10, 8, '2026-12-04', 2, 'manual'),
(11, 5, '2026-12-04', 2, 'manual'),
(12, 6, '2026-12-04', 2, 'manual'),
(13, 7, '2026-12-05', 2, 'manual'),
(14, 8, '2026-12-05', 2, 'manual'),
(15, 5, '2026-12-05', 2, 'manual'),
(16, 6, '2026-12-05', 2, 'manual'),
(17, 7, '2026-12-07', 2, 'manual'),
(18, 8, '2026-12-07', 2, 'manual'),
(19, 5, '2026-12-07', 2, 'manual'),
(20, 6, '2026-12-07', 2, 'manual'),
(21, 7, '2026-12-08', 2, 'manual'),
(22, 8, '2026-12-08', 2, 'manual'),
(23, 5, '2026-12-08', 2, 'manual'),
(24, 6, '2026-12-08', 2, 'manual');

--
-- Indexes for dumped tables
--

--
-- Indexes for table `activity_logs`
--
ALTER TABLE `activity_logs`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_log_user` (`user_id`,`created_at`),
  ADD KEY `idx_log_action` (`action`),
  ADD KEY `idx_log_time` (`created_at`);

--
-- Indexes for table `answers`
--
ALTER TABLE `answers`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_answer` (`attempt_id`,`question_id`),
  ADD KEY `fk_ans_question` (`question_id`),
  ADD KEY `fk_ans_option` (`selected_option_id`);

--
-- Indexes for table `approval_workflows`
--
ALTER TABLE `approval_workflows`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_wf_type` (`request_type`,`is_active`),
  ADD KEY `fk_wf_pos` (`target_position_id`);

--
-- Indexes for table `approval_workflow_steps`
--
ALTER TABLE `approval_workflow_steps`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_step` (`workflow_id`,`step_order`),
  ADD KEY `fk_st_pos` (`approver_position_id`);

--
-- Indexes for table `attendance`
--
ALTER TABLE `attendance`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_att` (`user_id`,`work_date`);

--
-- Indexes for table `call_members`
--
ALTER TABLE `call_members`
  ADD PRIMARY KEY (`room_id`,`user_id`);

--
-- Indexes for table `call_signals`
--
ALTER TABLE `call_signals`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_sig` (`room_id`,`to_user`,`id`);

--
-- Indexes for table `certificates`
--
ALTER TABLE `certificates`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_cert_user_course` (`user_id`,`course_id`),
  ADD UNIQUE KEY `uq_cert_code` (`code`),
  ADD KEY `fk_cert_course` (`course_id`);

--
-- Indexes for table `chat_members`
--
ALTER TABLE `chat_members`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_member` (`room_id`,`user_id`),
  ADD KEY `fk_cm_user` (`user_id`);

--
-- Indexes for table `chat_rooms`
--
ALTER TABLE `chat_rooms`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_course_room` (`course_id`),
  ADD KEY `fk_cr_user` (`created_by`);

--
-- Indexes for table `courses`
--
ALTER TABLE `courses`
  ADD PRIMARY KEY (`id`),
  ADD KEY `fk_courses_teacher` (`teacher_id`),
  ADD KEY `idx_courses_status` (`status`);

--
-- Indexes for table `departments`
--
ALTER TABLE `departments`
  ADD PRIMARY KEY (`id`),
  ADD KEY `fk_dep_parent` (`parent_id`);

--
-- Indexes for table `enrollments`
--
ALTER TABLE `enrollments`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_enroll` (`user_id`,`course_id`),
  ADD KEY `fk_enroll_course` (`course_id`);

--
-- Indexes for table `forum_comments`
--
ALTER TABLE `forum_comments`
  ADD PRIMARY KEY (`id`),
  ADD KEY `fk_fc_post` (`post_id`),
  ADD KEY `fk_fc_user` (`user_id`);

--
-- Indexes for table `forum_posts`
--
ALTER TABLE `forum_posts`
  ADD PRIMARY KEY (`id`),
  ADD KEY `fk_fp_user` (`user_id`),
  ADD KEY `idx_fp_course` (`course_id`,`created_at`);

--
-- Indexes for table `leave_requests`
--
ALTER TABLE `leave_requests`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_lv_user` (`user_id`,`from_date`),
  ADD KEY `fk_lv_type` (`leave_type_id`);

--
-- Indexes for table `leave_types`
--
ALTER TABLE `leave_types`
  ADD PRIMARY KEY (`id`);

--
-- Indexes for table `lessons`
--
ALTER TABLE `lessons`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_lessons_order` (`course_id`,`order_num`);

--
-- Indexes for table `lesson_progress`
--
ALTER TABLE `lesson_progress`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_progress` (`user_id`,`lesson_id`),
  ADD KEY `fk_lp_lesson` (`lesson_id`);

--
-- Indexes for table `live_sessions`
--
ALTER TABLE `live_sessions`
  ADD PRIMARY KEY (`id`),
  ADD KEY `fk_live_course` (`course_id`),
  ADD KEY `idx_live_start` (`start_at`);

--
-- Indexes for table `messages`
--
ALTER TABLE `messages`
  ADD PRIMARY KEY (`id`),
  ADD KEY `fk_msg_user` (`user_id`),
  ADD KEY `idx_msg_room_id` (`room_id`,`id`);

--
-- Indexes for table `notifications`
--
ALTER TABLE `notifications`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_notif_dedupe` (`user_id`,`dedupe_key`),
  ADD KEY `idx_notif` (`user_id`,`is_read`);

--
-- Indexes for table `options`
--
ALTER TABLE `options`
  ADD PRIMARY KEY (`id`),
  ADD KEY `fk_opt_question` (`question_id`);

--
-- Indexes for table `overtime_requests`
--
ALTER TABLE `overtime_requests`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_ot_user` (`user_id`,`ot_date`);

--
-- Indexes for table `point_log`
--
ALTER TABLE `point_log`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_point` (`user_id`,`reason`,`ref_id`),
  ADD KEY `idx_point_time` (`created_at`);

--
-- Indexes for table `positions`
--
ALTER TABLE `positions`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `code` (`code`);

--
-- Indexes for table `questions`
--
ALTER TABLE `questions`
  ADD PRIMARY KEY (`id`),
  ADD KEY `fk_q_quiz` (`quiz_id`);

--
-- Indexes for table `quizzes`
--
ALTER TABLE `quizzes`
  ADD PRIMARY KEY (`id`),
  ADD KEY `fk_quiz_course` (`course_id`),
  ADD KEY `fk_quiz_user` (`created_by`);

--
-- Indexes for table `quiz_attempts`
--
ALTER TABLE `quiz_attempts`
  ADD PRIMARY KEY (`id`),
  ADD KEY `fk_att_quiz` (`quiz_id`),
  ADD KEY `idx_att_user_quiz` (`user_id`,`quiz_id`);

--
-- Indexes for table `quiz_audience`
--
ALTER TABLE `quiz_audience`
  ADD PRIMARY KEY (`quiz_id`,`user_id`),
  ADD KEY `idx_qaud_user` (`user_id`);

--
-- Indexes for table `request_approval_logs`
--
ALTER TABLE `request_approval_logs`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_log_req` (`request_type`,`request_id`,`step_order`),
  ADD KEY `idx_log_approver` (`approver_id`,`status`);

--
-- Indexes for table `schedule_batch_requests`
--
ALTER TABLE `schedule_batch_requests`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_sbr_user` (`user_id`,`status`),
  ADD KEY `fk_sbr_dep` (`department_id`);

--
-- Indexes for table `schedule_permissions`
--
ALTER TABLE `schedule_permissions`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_schperm` (`user_id`,`department_id`),
  ADD KEY `fk_sp_dep` (`department_id`),
  ADD KEY `fk_sp_by` (`granted_by`);

--
-- Indexes for table `settings`
--
ALTER TABLE `settings`
  ADD PRIMARY KEY (`k`);

--
-- Indexes for table `shifts`
--
ALTER TABLE `shifts`
  ADD PRIMARY KEY (`id`);

--
-- Indexes for table `shift_requests`
--
ALTER TABLE `shift_requests`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_sr_user` (`user_id`,`status`),
  ADD KEY `fk_sr_shift` (`shift_id`);

--
-- Indexes for table `study_days`
--
ALTER TABLE `study_days`
  ADD PRIMARY KEY (`user_id`,`study_date`);

--
-- Indexes for table `surveys`
--
ALTER TABLE `surveys`
  ADD PRIMARY KEY (`id`),
  ADD KEY `fk_survey_course` (`course_id`),
  ADD KEY `fk_survey_user` (`created_by`);

--
-- Indexes for table `survey_answers`
--
ALTER TABLE `survey_answers`
  ADD PRIMARY KEY (`id`),
  ADD KEY `fk_sa_response` (`response_id`),
  ADD KEY `fk_sa_question` (`question_id`),
  ADD KEY `fk_sa_option` (`option_id`);

--
-- Indexes for table `survey_departments`
--
ALTER TABLE `survey_departments`
  ADD PRIMARY KEY (`survey_id`,`department_id`),
  ADD KEY `idx_sd_dept` (`department_id`);

--
-- Indexes for table `survey_options`
--
ALTER TABLE `survey_options`
  ADD PRIMARY KEY (`id`),
  ADD KEY `fk_so_question` (`question_id`);

--
-- Indexes for table `survey_questions`
--
ALTER TABLE `survey_questions`
  ADD PRIMARY KEY (`id`),
  ADD KEY `fk_sq_survey` (`survey_id`);

--
-- Indexes for table `survey_responses`
--
ALTER TABLE `survey_responses`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_response` (`survey_id`,`user_id`),
  ADD KEY `fk_survey_responses_user` (`user_id`);

--
-- Indexes for table `users`
--
ALTER TABLE `users`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `employee_code` (`employee_code`),
  ADD UNIQUE KEY `username` (`username`),
  ADD UNIQUE KEY `email` (`email`),
  ADD KEY `idx_users_pos` (`position_id`),
  ADD KEY `idx_users_dep` (`department_id`),
  ADD KEY `fk_users_mgr` (`manager_id`);

--
-- Indexes for table `user_badges`
--
ALTER TABLE `user_badges`
  ADD PRIMARY KEY (`user_id`,`badge_code`);

--
-- Indexes for table `work_schedules`
--
ALTER TABLE `work_schedules`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_sched` (`user_id`,`work_date`),
  ADD KEY `idx_sched_date` (`work_date`,`shift_id`),
  ADD KEY `fk_sch_shift` (`shift_id`);

--
-- AUTO_INCREMENT for dumped tables
--

--
-- AUTO_INCREMENT for table `activity_logs`
--
ALTER TABLE `activity_logs`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=42;

--
-- AUTO_INCREMENT for table `answers`
--
ALTER TABLE `answers`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `approval_workflows`
--
ALTER TABLE `approval_workflows`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=11;

--
-- AUTO_INCREMENT for table `approval_workflow_steps`
--
ALTER TABLE `approval_workflow_steps`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=53;

--
-- AUTO_INCREMENT for table `attendance`
--
ALTER TABLE `attendance`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `call_signals`
--
ALTER TABLE `call_signals`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `certificates`
--
ALTER TABLE `certificates`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `chat_members`
--
ALTER TABLE `chat_members`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=6;

--
-- AUTO_INCREMENT for table `chat_rooms`
--
ALTER TABLE `chat_rooms`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=3;

--
-- AUTO_INCREMENT for table `courses`
--
ALTER TABLE `courses`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=3;

--
-- AUTO_INCREMENT for table `departments`
--
ALTER TABLE `departments`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=7;

--
-- AUTO_INCREMENT for table `enrollments`
--
ALTER TABLE `enrollments`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=4;

--
-- AUTO_INCREMENT for table `forum_comments`
--
ALTER TABLE `forum_comments`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `forum_posts`
--
ALTER TABLE `forum_posts`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=2;

--
-- AUTO_INCREMENT for table `leave_requests`
--
ALTER TABLE `leave_requests`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `leave_types`
--
ALTER TABLE `leave_types`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=5;

--
-- AUTO_INCREMENT for table `lessons`
--
ALTER TABLE `lessons`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=5;

--
-- AUTO_INCREMENT for table `lesson_progress`
--
ALTER TABLE `lesson_progress`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `live_sessions`
--
ALTER TABLE `live_sessions`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `messages`
--
ALTER TABLE `messages`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=3;

--
-- AUTO_INCREMENT for table `notifications`
--
ALTER TABLE `notifications`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=2;

--
-- AUTO_INCREMENT for table `options`
--
ALTER TABLE `options`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=9;

--
-- AUTO_INCREMENT for table `overtime_requests`
--
ALTER TABLE `overtime_requests`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `point_log`
--
ALTER TABLE `point_log`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `positions`
--
ALTER TABLE `positions`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=11;

--
-- AUTO_INCREMENT for table `questions`
--
ALTER TABLE `questions`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=4;

--
-- AUTO_INCREMENT for table `quizzes`
--
ALTER TABLE `quizzes`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=2;

--
-- AUTO_INCREMENT for table `quiz_attempts`
--
ALTER TABLE `quiz_attempts`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `request_approval_logs`
--
ALTER TABLE `request_approval_logs`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `schedule_batch_requests`
--
ALTER TABLE `schedule_batch_requests`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `schedule_permissions`
--
ALTER TABLE `schedule_permissions`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=2;

--
-- AUTO_INCREMENT for table `shifts`
--
ALTER TABLE `shifts`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=6;

--
-- AUTO_INCREMENT for table `shift_requests`
--
ALTER TABLE `shift_requests`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `surveys`
--
ALTER TABLE `surveys`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=2;

--
-- AUTO_INCREMENT for table `survey_answers`
--
ALTER TABLE `survey_answers`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `survey_options`
--
ALTER TABLE `survey_options`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=9;

--
-- AUTO_INCREMENT for table `survey_questions`
--
ALTER TABLE `survey_questions`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=4;

--
-- AUTO_INCREMENT for table `survey_responses`
--
ALTER TABLE `survey_responses`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `users`
--
ALTER TABLE `users`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=22;

--
-- AUTO_INCREMENT for table `work_schedules`
--
ALTER TABLE `work_schedules`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=34;

--
-- Constraints for dumped tables
--

--
-- Constraints for table `activity_logs`
--
ALTER TABLE `activity_logs`
  ADD CONSTRAINT `fk_alog_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL;

--
-- Constraints for table `answers`
--
ALTER TABLE `answers`
  ADD CONSTRAINT `fk_ans_attempt` FOREIGN KEY (`attempt_id`) REFERENCES `quiz_attempts` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `fk_ans_option` FOREIGN KEY (`selected_option_id`) REFERENCES `options` (`id`) ON DELETE SET NULL,
  ADD CONSTRAINT `fk_ans_question` FOREIGN KEY (`question_id`) REFERENCES `questions` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `approval_workflows`
--
ALTER TABLE `approval_workflows`
  ADD CONSTRAINT `fk_wf_pos` FOREIGN KEY (`target_position_id`) REFERENCES `positions` (`id`) ON DELETE SET NULL;

--
-- Constraints for table `approval_workflow_steps`
--
ALTER TABLE `approval_workflow_steps`
  ADD CONSTRAINT `fk_st_pos` FOREIGN KEY (`approver_position_id`) REFERENCES `positions` (`id`),
  ADD CONSTRAINT `fk_st_wf` FOREIGN KEY (`workflow_id`) REFERENCES `approval_workflows` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `attendance`
--
ALTER TABLE `attendance`
  ADD CONSTRAINT `fk_att_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `certificates`
--
ALTER TABLE `certificates`
  ADD CONSTRAINT `fk_cert_course` FOREIGN KEY (`course_id`) REFERENCES `courses` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `fk_cert_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `chat_members`
--
ALTER TABLE `chat_members`
  ADD CONSTRAINT `fk_cm_room` FOREIGN KEY (`room_id`) REFERENCES `chat_rooms` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `fk_cm_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `chat_rooms`
--
ALTER TABLE `chat_rooms`
  ADD CONSTRAINT `fk_cr_course` FOREIGN KEY (`course_id`) REFERENCES `courses` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `fk_cr_user` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `courses`
--
ALTER TABLE `courses`
  ADD CONSTRAINT `fk_courses_teacher` FOREIGN KEY (`teacher_id`) REFERENCES `users` (`id`);

--
-- Constraints for table `departments`
--
ALTER TABLE `departments`
  ADD CONSTRAINT `fk_dep_parent` FOREIGN KEY (`parent_id`) REFERENCES `departments` (`id`) ON DELETE SET NULL;

--
-- Constraints for table `enrollments`
--
ALTER TABLE `enrollments`
  ADD CONSTRAINT `fk_enroll_course` FOREIGN KEY (`course_id`) REFERENCES `courses` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `fk_enroll_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `forum_comments`
--
ALTER TABLE `forum_comments`
  ADD CONSTRAINT `fk_fc_post` FOREIGN KEY (`post_id`) REFERENCES `forum_posts` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `fk_fc_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `forum_posts`
--
ALTER TABLE `forum_posts`
  ADD CONSTRAINT `fk_fp_course` FOREIGN KEY (`course_id`) REFERENCES `courses` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `fk_fp_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `leave_requests`
--
ALTER TABLE `leave_requests`
  ADD CONSTRAINT `fk_lv_type` FOREIGN KEY (`leave_type_id`) REFERENCES `leave_types` (`id`),
  ADD CONSTRAINT `fk_lv_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `lessons`
--
ALTER TABLE `lessons`
  ADD CONSTRAINT `fk_lessons_course` FOREIGN KEY (`course_id`) REFERENCES `courses` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `lesson_progress`
--
ALTER TABLE `lesson_progress`
  ADD CONSTRAINT `fk_lp_lesson` FOREIGN KEY (`lesson_id`) REFERENCES `lessons` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `fk_lp_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `live_sessions`
--
ALTER TABLE `live_sessions`
  ADD CONSTRAINT `fk_live_course` FOREIGN KEY (`course_id`) REFERENCES `courses` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `messages`
--
ALTER TABLE `messages`
  ADD CONSTRAINT `fk_msg_room` FOREIGN KEY (`room_id`) REFERENCES `chat_rooms` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `fk_msg_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `notifications`
--
ALTER TABLE `notifications`
  ADD CONSTRAINT `fk_notif_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `options`
--
ALTER TABLE `options`
  ADD CONSTRAINT `fk_opt_question` FOREIGN KEY (`question_id`) REFERENCES `questions` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `overtime_requests`
--
ALTER TABLE `overtime_requests`
  ADD CONSTRAINT `fk_ot_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `point_log`
--
ALTER TABLE `point_log`
  ADD CONSTRAINT `fk_pl_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `questions`
--
ALTER TABLE `questions`
  ADD CONSTRAINT `fk_q_quiz` FOREIGN KEY (`quiz_id`) REFERENCES `quizzes` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `quizzes`
--
ALTER TABLE `quizzes`
  ADD CONSTRAINT `fk_quiz_course` FOREIGN KEY (`course_id`) REFERENCES `courses` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `fk_quiz_user` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`);

--
-- Constraints for table `quiz_attempts`
--
ALTER TABLE `quiz_attempts`
  ADD CONSTRAINT `fk_att_quiz` FOREIGN KEY (`quiz_id`) REFERENCES `quizzes` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `fk_quiz_attempts_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `quiz_audience`
--
ALTER TABLE `quiz_audience`
  ADD CONSTRAINT `fk_qaud_quiz` FOREIGN KEY (`quiz_id`) REFERENCES `quizzes` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `fk_qaud_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `request_approval_logs`
--
ALTER TABLE `request_approval_logs`
  ADD CONSTRAINT `fk_log_approver` FOREIGN KEY (`approver_id`) REFERENCES `users` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `schedule_batch_requests`
--
ALTER TABLE `schedule_batch_requests`
  ADD CONSTRAINT `fk_sbr_dep` FOREIGN KEY (`department_id`) REFERENCES `departments` (`id`) ON DELETE SET NULL,
  ADD CONSTRAINT `fk_sbr_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `schedule_permissions`
--
ALTER TABLE `schedule_permissions`
  ADD CONSTRAINT `fk_sp_by` FOREIGN KEY (`granted_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  ADD CONSTRAINT `fk_sp_dep` FOREIGN KEY (`department_id`) REFERENCES `departments` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `fk_sp_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `shift_requests`
--
ALTER TABLE `shift_requests`
  ADD CONSTRAINT `fk_sr_shift` FOREIGN KEY (`shift_id`) REFERENCES `shifts` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `fk_sr_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `study_days`
--
ALTER TABLE `study_days`
  ADD CONSTRAINT `fk_sd_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `surveys`
--
ALTER TABLE `surveys`
  ADD CONSTRAINT `fk_survey_course` FOREIGN KEY (`course_id`) REFERENCES `courses` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `fk_survey_user` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`);

--
-- Constraints for table `survey_answers`
--
ALTER TABLE `survey_answers`
  ADD CONSTRAINT `fk_sa_option` FOREIGN KEY (`option_id`) REFERENCES `survey_options` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `fk_sa_question` FOREIGN KEY (`question_id`) REFERENCES `survey_questions` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `fk_sa_response` FOREIGN KEY (`response_id`) REFERENCES `survey_responses` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `survey_departments`
--
ALTER TABLE `survey_departments`
  ADD CONSTRAINT `fk_sd_dept` FOREIGN KEY (`department_id`) REFERENCES `departments` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `fk_sd_survey` FOREIGN KEY (`survey_id`) REFERENCES `surveys` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `survey_options`
--
ALTER TABLE `survey_options`
  ADD CONSTRAINT `fk_so_question` FOREIGN KEY (`question_id`) REFERENCES `survey_questions` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `survey_questions`
--
ALTER TABLE `survey_questions`
  ADD CONSTRAINT `fk_sq_survey` FOREIGN KEY (`survey_id`) REFERENCES `surveys` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `survey_responses`
--
ALTER TABLE `survey_responses`
  ADD CONSTRAINT `fk_sr_survey` FOREIGN KEY (`survey_id`) REFERENCES `surveys` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `fk_survey_responses_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `users`
--
ALTER TABLE `users`
  ADD CONSTRAINT `fk_users_dep` FOREIGN KEY (`department_id`) REFERENCES `departments` (`id`) ON DELETE SET NULL,
  ADD CONSTRAINT `fk_users_mgr` FOREIGN KEY (`manager_id`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  ADD CONSTRAINT `fk_users_pos` FOREIGN KEY (`position_id`) REFERENCES `positions` (`id`) ON DELETE SET NULL;

--
-- Constraints for table `user_badges`
--
ALTER TABLE `user_badges`
  ADD CONSTRAINT `fk_ub_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `work_schedules`
--
ALTER TABLE `work_schedules`
  ADD CONSTRAINT `fk_sch_shift` FOREIGN KEY (`shift_id`) REFERENCES `shifts` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `fk_sch_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE;
COMMIT;

/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;

-- =====================================================================
-- BẢO MẬT: mọi tài khoản mẫu (mật khẩu 123456) bắt buộc đổi mật khẩu ở lần đăng nhập đầu tiên.
-- Trước khi dùng thật hãy XÓA các tài khoản mẫu hoặc đổi mật khẩu của chúng.
-- =====================================================================
UPDATE `users` SET `must_change_pw` = 1;
COMMIT;
