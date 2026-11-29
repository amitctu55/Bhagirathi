-- =============================================================================
-- Bhagirathi Enterprises - Complete Database Schema
-- Engine  : InnoDB
-- Charset : utf8mb4 / utf8mb4_unicode_ci
-- Author  : Generated for Bhagirathi Enterprises ERP
-- Version : 1.0.0
-- =============================================================================

SET NAMES utf8mb4;
SET CHARACTER SET utf8mb4;
SET time_zone = '+05:30';
SET foreign_key_checks = 0;
SET sql_mode = 'NO_ENGINE_SUBSTITUTION';

-- -----------------------------------------------------------------------------
-- Database
-- -----------------------------------------------------------------------------
CREATE DATABASE IF NOT EXISTS `bhagirathi`
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

USE `bhagirathi`;

-- =============================================================================
-- TABLE 1 : admins
-- =============================================================================
DROP TABLE IF EXISTS `admins`;
CREATE TABLE `admins` (
  `id`         INT UNSIGNED     NOT NULL AUTO_INCREMENT,
  `username`   VARCHAR(60)      NOT NULL,
  `email`      VARCHAR(180)     NOT NULL,
  `password`   VARCHAR(255)     NOT NULL COMMENT 'bcrypt hash',
  `role`       ENUM('super_admin','admin','staff') NOT NULL DEFAULT 'admin',
  `is_active`  TINYINT(1)       NOT NULL DEFAULT 1,
  `last_login`     DATETIME                  DEFAULT NULL,
  `remember_token` VARCHAR(64)               DEFAULT NULL,
  `created_at` DATETIME         NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_admins_username` (`username`),
  UNIQUE KEY `uq_admins_email`    (`email`)
) ENGINE=InnoDB
  DEFAULT CHARSET=utf8mb4
  COLLATE=utf8mb4_unicode_ci
  COMMENT='Portal administrator accounts';

-- =============================================================================
-- TABLE 2 : company_settings
-- =============================================================================
DROP TABLE IF EXISTS `company_settings`;
CREATE TABLE `company_settings` (
  `id`                   TINYINT UNSIGNED NOT NULL AUTO_INCREMENT,
  -- Identity
  `company_name`         VARCHAR(200)     NOT NULL,
  `tagline`              VARCHAR(300)              DEFAULT NULL,
  `logo_path`            VARCHAR(500)              DEFAULT NULL,
  -- Address
  `address`              TEXT                      DEFAULT NULL,
  `city`                 VARCHAR(100)              DEFAULT NULL,
  `state`                VARCHAR(100)              DEFAULT NULL,
  `state_code`           CHAR(2)                   DEFAULT NULL COMMENT 'GST state code',
  `pincode`              CHAR(6)                   DEFAULT NULL,
  -- Registrations
  `gstin`                VARCHAR(15)               DEFAULT NULL,
  `pan`                  VARCHAR(10)               DEFAULT NULL,
  `msme_number`          VARCHAR(50)               DEFAULT NULL,
  `cin`                  VARCHAR(21)               DEFAULT NULL,
  -- Contact
  `phone`                VARCHAR(20)               DEFAULT NULL,
  `email`                VARCHAR(180)              DEFAULT NULL,
  `website`              VARCHAR(255)              DEFAULT NULL,
  -- Bank
  `bank_name`            VARCHAR(150)              DEFAULT NULL,
  `account_number`       VARCHAR(30)               DEFAULT NULL,
  `ifsc`                 VARCHAR(11)               DEFAULT NULL,
  `branch`               VARCHAR(150)              DEFAULT NULL,
  -- UPI / Digital
  `upi_id`               VARCHAR(100)              DEFAULT NULL,
  `upi_qr_path`          VARCHAR(500)              DEFAULT NULL,
  -- Documents
  `signature_path`       VARCHAR(500)              DEFAULT NULL,
  `stamp_path`           VARCHAR(500)              DEFAULT NULL,
  -- Legal / Operational
  `terms_conditions`     TEXT                      DEFAULT NULL,
  `working_hours`        VARCHAR(200)              DEFAULT NULL,
  `financial_year`       VARCHAR(9)                DEFAULT NULL COMMENT 'e.g. 2026-27',
  -- Numbering prefixes
  `invoice_prefix`       VARCHAR(20)               DEFAULT 'INV',
  `quotation_prefix`     VARCHAR(20)               DEFAULT 'QTN',
  `updated_at`           DATETIME         NOT NULL DEFAULT CURRENT_TIMESTAMP
                                          ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB
  DEFAULT CHARSET=utf8mb4
  COLLATE=utf8mb4_unicode_ci
  COMMENT='Single-row company configuration (always id=1)';

-- =============================================================================
-- TABLE 3 : clients
-- =============================================================================
DROP TABLE IF EXISTS `clients`;
CREATE TABLE `clients` (
  `id`                   INT UNSIGNED     NOT NULL AUTO_INCREMENT,
  `business_name`        VARCHAR(255)     NOT NULL,
  `contact_person`       VARCHAR(150)              DEFAULT NULL,
  `phone`                VARCHAR(20)               DEFAULT NULL,
  `email`                VARCHAR(180)              DEFAULT NULL,
  -- Billing address
  `billing_address`      TEXT                      DEFAULT NULL,
  `billing_city`         VARCHAR(100)              DEFAULT NULL,
  `billing_state`        VARCHAR(100)              DEFAULT NULL,
  `billing_state_code`   CHAR(2)                   DEFAULT NULL,
  `billing_pincode`      CHAR(6)                   DEFAULT NULL,
  -- Shipping address (if different)
  `shipping_address`     TEXT                      DEFAULT NULL,
  `shipping_city`        VARCHAR(100)              DEFAULT NULL,
  `shipping_state`       VARCHAR(100)              DEFAULT NULL,
  `shipping_state_code`  CHAR(2)                   DEFAULT NULL,
  `shipping_pincode`     CHAR(6)                   DEFAULT NULL,
  -- Tax identifiers
  `gstin`                VARCHAR(15)               DEFAULT NULL,
  `pan`                  VARCHAR(10)               DEFAULT NULL,
  `client_type`          ENUM('B2B','B2C')  NOT NULL DEFAULT 'B2B',
  `notes`                TEXT                      DEFAULT NULL,
  `status`               ENUM('active','inactive') NOT NULL DEFAULT 'active',
  `created_at`           DATETIME         NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at`           DATETIME         NOT NULL DEFAULT CURRENT_TIMESTAMP
                                          ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_clients_business_name` (`business_name`(100)),
  KEY `idx_clients_phone`         (`phone`),
  KEY `idx_clients_email`         (`email`),
  KEY `idx_clients_status`        (`status`)
) ENGINE=InnoDB
  DEFAULT CHARSET=utf8mb4
  COLLATE=utf8mb4_unicode_ci
  COMMENT='Customer / client master';

-- =============================================================================
-- TABLE 4 : items_catalog
-- =============================================================================
DROP TABLE IF EXISTS `items_catalog`;
CREATE TABLE `items_catalog` (
  `id`           INT UNSIGNED   NOT NULL AUTO_INCREMENT,
  `item_name`    VARCHAR(255)   NOT NULL,
  `description`  TEXT                    DEFAULT NULL,
  `hsn_sac_code` VARCHAR(10)             DEFAULT NULL COMMENT 'HSN (goods) or SAC (services) code',
  `unit`         ENUM('Nos','Kg','Sq.Ft','Hrs','Set','Mtr','Ltr','MT','Rft')
                                NOT NULL DEFAULT 'Nos',
  `default_rate` DECIMAL(15,2)  NOT NULL DEFAULT 0.00,
  `gst_rate`     DECIMAL(5,2)   NOT NULL DEFAULT 18.00 COMMENT 'GST % (5/12/18/28)',
  `item_type`    ENUM('product','service') NOT NULL DEFAULT 'product',
  `status`       ENUM('active','inactive') NOT NULL DEFAULT 'active',
  `created_at`   DATETIME       NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_items_catalog_item_name` (`item_name`(100)),
  KEY `idx_items_catalog_hsn`       (`hsn_sac_code`),
  KEY `idx_items_catalog_type`      (`item_type`),
  KEY `idx_items_catalog_status`    (`status`)
) ENGINE=InnoDB
  DEFAULT CHARSET=utf8mb4
  COLLATE=utf8mb4_unicode_ci
  COMMENT='Product and service master catalogue';

-- =============================================================================
-- TABLE 5 : quotations
-- =============================================================================
DROP TABLE IF EXISTS `quotations`;
CREATE TABLE `quotations` (
  `id`                       INT UNSIGNED   NOT NULL AUTO_INCREMENT,
  `quotation_number`         VARCHAR(50)    NOT NULL,
  `client_id`                INT UNSIGNED   NOT NULL,
  `quotation_date`           DATE           NOT NULL,
  `valid_until`              DATE                    DEFAULT NULL,
  `subject`                  VARCHAR(500)            DEFAULT NULL,
  -- Supply details
  `place_of_supply`          VARCHAR(100)            DEFAULT NULL,
  `place_of_supply_state_code` CHAR(2)               DEFAULT NULL,
  -- Financials
  `subtotal`                 DECIMAL(15,2)  NOT NULL DEFAULT 0.00 COMMENT 'Sum of line totals before discount',
  `total_discount`           DECIMAL(15,2)  NOT NULL DEFAULT 0.00,
  `taxable_value`            DECIMAL(15,2)  NOT NULL DEFAULT 0.00,
  `cgst_amount`              DECIMAL(15,2)  NOT NULL DEFAULT 0.00,
  `sgst_amount`              DECIMAL(15,2)  NOT NULL DEFAULT 0.00,
  `igst_amount`              DECIMAL(15,2)  NOT NULL DEFAULT 0.00,
  `round_off`                DECIMAL(8,2)   NOT NULL DEFAULT 0.00,
  `grand_total`              DECIMAL(15,2)  NOT NULL DEFAULT 0.00,
  `amount_in_words`          VARCHAR(1000)           DEFAULT NULL,
  -- Text blocks
  `notes`                    TEXT                    DEFAULT NULL,
  `terms_conditions`         TEXT                    DEFAULT NULL,
  -- Workflow
  `status`                   ENUM('draft','sent','accepted','rejected','converted')
                                            NOT NULL DEFAULT 'draft',
  `converted_to_invoice_id`  INT UNSIGNED            DEFAULT NULL COMMENT 'Set when converted to invoice',
  `created_at`               DATETIME       NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at`               DATETIME       NOT NULL DEFAULT CURRENT_TIMESTAMP
                                            ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_quotations_number` (`quotation_number`),
  KEY `idx_quotations_client_id`    (`client_id`),
  KEY `idx_quotations_date`         (`quotation_date`),
  KEY `idx_quotations_status`       (`status`),
  CONSTRAINT `fk_quotations_client`
    FOREIGN KEY (`client_id`) REFERENCES `clients` (`id`)
    ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB
  DEFAULT CHARSET=utf8mb4
  COLLATE=utf8mb4_unicode_ci
  COMMENT='Sales quotations / estimates';

-- =============================================================================
-- TABLE 6 : quotation_items
-- =============================================================================
DROP TABLE IF EXISTS `quotation_items`;
CREATE TABLE `quotation_items` (
  `id`               INT UNSIGNED   NOT NULL AUTO_INCREMENT,
  `quotation_id`     INT UNSIGNED   NOT NULL,
  `item_name`        VARCHAR(255)   NOT NULL,
  `description`      TEXT                    DEFAULT NULL,
  `hsn_sac_code`     VARCHAR(10)             DEFAULT NULL,
  `unit`             VARCHAR(20)             DEFAULT 'Nos',
  `qty`              DECIMAL(15,3)  NOT NULL DEFAULT 1.000,
  `rate`             DECIMAL(15,2)  NOT NULL DEFAULT 0.00,
  `discount_percent` DECIMAL(5,2)   NOT NULL DEFAULT 0.00,
  `taxable_amount`   DECIMAL(15,2)  NOT NULL DEFAULT 0.00,
  `gst_rate`         DECIMAL(5,2)   NOT NULL DEFAULT 18.00,
  `cgst_amount`      DECIMAL(15,2)  NOT NULL DEFAULT 0.00,
  `sgst_amount`      DECIMAL(15,2)  NOT NULL DEFAULT 0.00,
  `igst_amount`      DECIMAL(15,2)  NOT NULL DEFAULT 0.00,
  `total_amount`     DECIMAL(15,2)  NOT NULL DEFAULT 0.00,
  `sort_order`       SMALLINT       NOT NULL DEFAULT 0,
  PRIMARY KEY (`id`),
  KEY `idx_qi_quotation_id` (`quotation_id`),
  CONSTRAINT `fk_qi_quotation`
    FOREIGN KEY (`quotation_id`) REFERENCES `quotations` (`id`)
    ON UPDATE CASCADE ON DELETE CASCADE
) ENGINE=InnoDB
  DEFAULT CHARSET=utf8mb4
  COLLATE=utf8mb4_unicode_ci
  COMMENT='Line items belonging to a quotation';

-- =============================================================================
-- TABLE 7 : invoices
-- =============================================================================
DROP TABLE IF EXISTS `invoices`;
CREATE TABLE `invoices` (
  `id`                       INT UNSIGNED   NOT NULL AUTO_INCREMENT,
  `invoice_number`           VARCHAR(50)    NOT NULL,
  `quotation_id`             INT UNSIGNED            DEFAULT NULL COMMENT 'Source quotation if converted',
  `client_id`                INT UNSIGNED   NOT NULL,
  `invoice_date`             DATE           NOT NULL,
  `due_date`                 DATE                    DEFAULT NULL,
  `subject`                  VARCHAR(500)            DEFAULT NULL,
  -- Supply details
  `place_of_supply`          VARCHAR(100)            DEFAULT NULL,
  `place_of_supply_state_code` CHAR(2)               DEFAULT NULL,
  -- Reference numbers
  `po_number`                VARCHAR(100)            DEFAULT NULL,
  `eway_bill_number`         VARCHAR(50)             DEFAULT NULL,
  `vehicle_number`           VARCHAR(20)             DEFAULT NULL,
  -- Financials
  `subtotal`                 DECIMAL(15,2)  NOT NULL DEFAULT 0.00,
  `total_discount`           DECIMAL(15,2)  NOT NULL DEFAULT 0.00,
  `taxable_value`            DECIMAL(15,2)  NOT NULL DEFAULT 0.00,
  `cgst_amount`              DECIMAL(15,2)  NOT NULL DEFAULT 0.00,
  `sgst_amount`              DECIMAL(15,2)  NOT NULL DEFAULT 0.00,
  `igst_amount`              DECIMAL(15,2)  NOT NULL DEFAULT 0.00,
  `round_off`                DECIMAL(8,2)   NOT NULL DEFAULT 0.00,
  `grand_total`              DECIMAL(15,2)  NOT NULL DEFAULT 0.00,
  `amount_in_words`          VARCHAR(1000)           DEFAULT NULL,
  `paid_amount`              DECIMAL(15,2)  NOT NULL DEFAULT 0.00,
  `balance_due`              DECIMAL(15,2)  NOT NULL DEFAULT 0.00,
  `payment_status`           ENUM('unpaid','partial','paid') NOT NULL DEFAULT 'unpaid',
  -- Text blocks
  `notes`                    TEXT                    DEFAULT NULL,
  `terms_conditions`         TEXT                    DEFAULT NULL,
  -- Workflow
  `status`                   ENUM('active','cancelled') NOT NULL DEFAULT 'active',
  `created_at`               DATETIME       NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at`               DATETIME       NOT NULL DEFAULT CURRENT_TIMESTAMP
                                            ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_invoices_number`     (`invoice_number`),
  KEY `idx_invoices_client_id`        (`client_id`),
  KEY `idx_invoices_quotation_id`     (`quotation_id`),
  KEY `idx_invoices_date`             (`invoice_date`),
  KEY `idx_invoices_due_date`         (`due_date`),
  KEY `idx_invoices_payment_status`   (`payment_status`),
  KEY `idx_invoices_status`           (`status`),
  CONSTRAINT `fk_invoices_client`
    FOREIGN KEY (`client_id`) REFERENCES `clients` (`id`)
    ON UPDATE CASCADE ON DELETE RESTRICT,
  CONSTRAINT `fk_invoices_quotation`
    FOREIGN KEY (`quotation_id`) REFERENCES `quotations` (`id`)
    ON UPDATE CASCADE ON DELETE SET NULL
) ENGINE=InnoDB
  DEFAULT CHARSET=utf8mb4
  COLLATE=utf8mb4_unicode_ci
  COMMENT='Tax invoices issued to clients';

-- Back-fill quotations.converted_to_invoice_id FK (invoices table now exists)
ALTER TABLE `quotations`
  ADD CONSTRAINT `fk_quotations_invoice`
    FOREIGN KEY (`converted_to_invoice_id`) REFERENCES `invoices` (`id`)
    ON UPDATE CASCADE ON DELETE SET NULL;

-- =============================================================================
-- TABLE 8 : invoice_items
-- =============================================================================
DROP TABLE IF EXISTS `invoice_items`;
CREATE TABLE `invoice_items` (
  `id`               INT UNSIGNED   NOT NULL AUTO_INCREMENT,
  `invoice_id`       INT UNSIGNED   NOT NULL,
  `item_name`        VARCHAR(255)   NOT NULL,
  `description`      TEXT                    DEFAULT NULL,
  `hsn_sac_code`     VARCHAR(10)             DEFAULT NULL,
  `unit`             VARCHAR(20)             DEFAULT 'Nos',
  `qty`              DECIMAL(15,3)  NOT NULL DEFAULT 1.000,
  `rate`             DECIMAL(15,2)  NOT NULL DEFAULT 0.00,
  `discount_percent` DECIMAL(5,2)   NOT NULL DEFAULT 0.00,
  `taxable_amount`   DECIMAL(15,2)  NOT NULL DEFAULT 0.00,
  `gst_rate`         DECIMAL(5,2)   NOT NULL DEFAULT 18.00,
  `cgst_amount`      DECIMAL(15,2)  NOT NULL DEFAULT 0.00,
  `sgst_amount`      DECIMAL(15,2)  NOT NULL DEFAULT 0.00,
  `igst_amount`      DECIMAL(15,2)  NOT NULL DEFAULT 0.00,
  `total_amount`     DECIMAL(15,2)  NOT NULL DEFAULT 0.00,
  `sort_order`       SMALLINT       NOT NULL DEFAULT 0,
  PRIMARY KEY (`id`),
  KEY `idx_ii_invoice_id` (`invoice_id`),
  CONSTRAINT `fk_ii_invoice`
    FOREIGN KEY (`invoice_id`) REFERENCES `invoices` (`id`)
    ON UPDATE CASCADE ON DELETE CASCADE
) ENGINE=InnoDB
  DEFAULT CHARSET=utf8mb4
  COLLATE=utf8mb4_unicode_ci
  COMMENT='Line items belonging to an invoice';

-- =============================================================================
-- TABLE 9 : payments
-- =============================================================================
DROP TABLE IF EXISTS `payments`;
CREATE TABLE `payments` (
  `id`                   INT UNSIGNED   NOT NULL AUTO_INCREMENT,
  `invoice_id`           INT UNSIGNED   NOT NULL,
  `payment_date`         DATE           NOT NULL,
  `amount`               DECIMAL(15,2)  NOT NULL,
  `payment_mode`         ENUM('NEFT','RTGS','UPI','Cheque','Cash','IMPS','Card')
                                        NOT NULL DEFAULT 'NEFT',
  `transaction_reference` VARCHAR(100)           DEFAULT NULL,
  `bank_name`            VARCHAR(150)            DEFAULT NULL,
  `cheque_number`        VARCHAR(30)             DEFAULT NULL,
  `notes`                TEXT                    DEFAULT NULL,
  `created_at`           DATETIME       NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_payments_invoice_id`   (`invoice_id`),
  KEY `idx_payments_payment_date` (`payment_date`),
  CONSTRAINT `fk_payments_invoice`
    FOREIGN KEY (`invoice_id`) REFERENCES `invoices` (`id`)
    ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB
  DEFAULT CHARSET=utf8mb4
  COLLATE=utf8mb4_unicode_ci
  COMMENT='Payment receipts against invoices';

-- =============================================================================
-- TABLE 10 : services  (public-facing website services)
-- =============================================================================
DROP TABLE IF EXISTS `services`;
CREATE TABLE `services` (
  `id`                INT UNSIGNED   NOT NULL AUTO_INCREMENT,
  `title`             VARCHAR(255)   NOT NULL,
  `icon_class`        VARCHAR(100)            DEFAULT NULL COMMENT 'Font Awesome / Bootstrap icon class',
  `short_description` VARCHAR(500)            DEFAULT NULL,
  `full_description`  TEXT                    DEFAULT NULL,
  `key_deliverables`  TEXT                    DEFAULT NULL COMMENT 'Newline-separated list',
  `sort_order`        SMALLINT       NOT NULL DEFAULT 0,
  `status`            ENUM('active','inactive') NOT NULL DEFAULT 'active',
  `created_at`        DATETIME       NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_services_status`     (`status`),
  KEY `idx_services_sort_order` (`sort_order`)
) ENGINE=InnoDB
  DEFAULT CHARSET=utf8mb4
  COLLATE=utf8mb4_unicode_ci
  COMMENT='Services listed on the public website';

-- =============================================================================
-- TABLE 11 : projects
-- =============================================================================
DROP TABLE IF EXISTS `projects`;
CREATE TABLE `projects` (
  `id`              INT UNSIGNED   NOT NULL AUTO_INCREMENT,
  `title`           VARCHAR(255)   NOT NULL,
  `client_name`     VARCHAR(255)            DEFAULT NULL,
  `project_scope`   VARCHAR(500)            DEFAULT NULL,
  `location`        VARCHAR(255)            DEFAULT NULL,
  `start_date`      DATE                    DEFAULT NULL,
  `completion_date` DATE                    DEFAULT NULL,
  `status`          ENUM('completed','ongoing') NOT NULL DEFAULT 'completed',
  `description`     TEXT                    DEFAULT NULL,
  `outcomes`        TEXT                    DEFAULT NULL,
  `image_path`      VARCHAR(500)            DEFAULT NULL,
  `featured`        TINYINT(1)     NOT NULL DEFAULT 0,
  `sort_order`      SMALLINT       NOT NULL DEFAULT 0,
  `created_at`      DATETIME       NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_projects_status`     (`status`),
  KEY `idx_projects_featured`   (`featured`),
  KEY `idx_projects_sort_order` (`sort_order`)
) ENGINE=InnoDB
  DEFAULT CHARSET=utf8mb4
  COLLATE=utf8mb4_unicode_ci
  COMMENT='Portfolio / case study projects';

-- =============================================================================
-- TABLE 12 : gallery
-- =============================================================================
DROP TABLE IF EXISTS `gallery`;
CREATE TABLE `gallery` (
  `id`         INT UNSIGNED   NOT NULL AUTO_INCREMENT,
  `title`      VARCHAR(255)            DEFAULT NULL,
  `image_path` VARCHAR(500)   NOT NULL,
  `category`   ENUM('operations','completed-sites','events','team-infrastructure','other')
                              NOT NULL DEFAULT 'other',
  `caption`    VARCHAR(500)            DEFAULT NULL,
  `sort_order` SMALLINT       NOT NULL DEFAULT 0,
  `status`     ENUM('active','inactive') NOT NULL DEFAULT 'active',
  `created_at` DATETIME       NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_gallery_category`   (`category`),
  KEY `idx_gallery_status`     (`status`),
  KEY `idx_gallery_sort_order` (`sort_order`)
) ENGINE=InnoDB
  DEFAULT CHARSET=utf8mb4
  COLLATE=utf8mb4_unicode_ci
  COMMENT='Website image gallery';

-- =============================================================================
-- TABLE 13 : inquiries
-- =============================================================================
DROP TABLE IF EXISTS `inquiries`;
CREATE TABLE `inquiries` (
  `id`                       INT UNSIGNED   NOT NULL AUTO_INCREMENT,
  `name`                     VARCHAR(150)   NOT NULL,
  `company_name`             VARCHAR(255)            DEFAULT NULL,
  `phone`                    VARCHAR(20)             DEFAULT NULL,
  `email`                    VARCHAR(180)            DEFAULT NULL,
  `service_required`         VARCHAR(255)            DEFAULT NULL,
  `message`                  TEXT                    DEFAULT NULL,
  `source`                   ENUM('contact-form','quote-modal','phone','email','referral')
                                            NOT NULL DEFAULT 'contact-form',
  `status`                   ENUM('new','contacted','quoted','closed')
                                            NOT NULL DEFAULT 'new',
  `notes`                    TEXT                    DEFAULT NULL,
  `converted_to_client_id`   INT UNSIGNED            DEFAULT NULL,
  `converted_to_quotation_id` INT UNSIGNED           DEFAULT NULL,
  `created_at`               DATETIME       NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_inquiries_status`      (`status`),
  KEY `idx_inquiries_created_at`  (`created_at`),
  KEY `idx_inquiries_client_id`   (`converted_to_client_id`),
  KEY `idx_inquiries_quotation_id`(`converted_to_quotation_id`),
  CONSTRAINT `fk_inquiries_client`
    FOREIGN KEY (`converted_to_client_id`) REFERENCES `clients` (`id`)
    ON UPDATE CASCADE ON DELETE SET NULL,
  CONSTRAINT `fk_inquiries_quotation`
    FOREIGN KEY (`converted_to_quotation_id`) REFERENCES `quotations` (`id`)
    ON UPDATE CASCADE ON DELETE SET NULL
) ENGINE=InnoDB
  DEFAULT CHARSET=utf8mb4
  COLLATE=utf8mb4_unicode_ci
  COMMENT='Website contact / quote inquiry submissions';

-- ============================================================================
SET foreign_key_checks = 1;
-- ============================================================================


-- =============================================================================
-- SEED DATA
-- =============================================================================

-- -----------------------------------------------------------------------------
-- admins  (password = bcrypt of 'Admin@1234', cost=12)
-- -----------------------------------------------------------------------------
INSERT INTO `admins` (`username`, `email`, `password`, `role`, `is_active`) VALUES
(
  'admin',
  'admin@bhagirathi.com',
  '$2y$12$cWYKV/7d4ASUi0OwaPWdgO8BfPjNoYOJADZBi7wxCt88peO1mPeMy',
  'super_admin',
  1
);

-- Hash generated via: password_hash('Admin@1234', PASSWORD_BCRYPT, ['cost'=>12])
-- Change this password immediately after first login.

-- -----------------------------------------------------------------------------
-- company_settings
-- -----------------------------------------------------------------------------
INSERT INTO `company_settings` (
  `id`, `company_name`, `tagline`, `address`, `city`, `state`, `state_code`,
  `pincode`, `gstin`, `pan`, `msme_number`, `phone`, `email`, `website`,
  `bank_name`, `account_number`, `ifsc`, `branch`, `upi_id`,
  `terms_conditions`, `working_hours`, `financial_year`,
  `invoice_prefix`, `quotation_prefix`
) VALUES (
  1,
  'Bhagirathi Enterprises',
  'Building Tomorrow, Delivering Today',
  'Near Bus Stand, Rishi Vihar Colony',
  'Dehradun',
  'Uttarakhand',
  '05',
  '248001',
  '05AABFB1234C1Z5',           -- placeholder GSTIN
  'AABFB1234C',                -- placeholder PAN
  'UDYAM-UK-00-0012345',       -- placeholder MSME
  '+91-9876543210',
  'info@bhagirathi.com',
  'https://www.bhagirathi.com',
  'State Bank of India',
  '00000012345678',
  'SBIN0001234',
  'Dehradun Main Branch',
  'bhagirathi@upi',
  'All disputes subject to Dehradun jurisdiction.\nPayment due within 30 days of invoice date.\nGoods once sold will not be taken back unless defective.',
  'Mon–Sat: 09:00 AM – 06:00 PM',
  '2026-27',
  'BE/INV',
  'BE/QTN'
);

-- -----------------------------------------------------------------------------
-- services  (5 enterprise / infrastructure / supply services)
-- -----------------------------------------------------------------------------
INSERT INTO `services`
  (`title`, `icon_class`, `short_description`, `full_description`, `key_deliverables`, `sort_order`, `status`)
VALUES
(
  'Civil & Structural Construction',
  'fas fa-hard-hat',
  'End-to-end civil construction services for industrial, commercial, and residential projects across Uttarakhand.',
  'Bhagirathi Enterprises delivers turnkey civil and structural construction solutions. Our experienced team handles everything from site preparation and foundation work to RCC framing, brickwork, plastering, and finishing—ensuring quality at every stage. We follow IS codes and green-building guidelines to deliver durable, compliant structures on schedule.',
  'Detailed project planning & BOQ preparation\nSite survey and soil investigation\nFoundation & sub-structure works\nRCC framing and brickwork\nPlumbing, electrical rough-in coordination\nFinal finishing and handover report',
  1,
  'active'
),
(
  'Infrastructure Supply & Procurement',
  'fas fa-boxes',
  'Reliable supply of construction materials, industrial equipment, and infrastructure components with pan-India sourcing.',
  'We act as a single-window procurement partner for large infrastructure projects. From cement, steel, and aggregates to specialised electro-mechanical equipment, our established vendor network ensures competitive pricing, quality verification (QC/QA), and timely delivery to remote project sites across the Himalayan belt.',
  'Vendor identification and qualification\nMaterial QC/QA at source\nLogistics and last-mile delivery\nInventory management at site\nGST-compliant supply documentation\nWarranty and after-sales coordination',
  2,
  'active'
),
(
  'Project Management & Consultancy',
  'fas fa-project-diagram',
  'Expert project management and technical consultancy for government, PSU, and private infrastructure projects.',
  'Our PMC division provides end-to-end project management services—from feasibility studies and DPR preparation through to construction supervision and project closeout. We deploy certified project managers and site engineers who coordinate multi-disciplinary teams, track milestones, and manage costs to keep projects on budget and schedule.',
  'Feasibility study and DPR preparation\nTender document preparation and bid management\nProject scheduling (MS Project / Primavera)\nQuality assurance and safety audits\nMilestone tracking and MIS reporting\nProject closeout and handover documentation',
  3,
  'active'
),
(
  'Electrical & MEP Works',
  'fas fa-bolt',
  'Comprehensive MEP (Mechanical, Electrical & Plumbing) solutions for industrial facilities and commercial complexes.',
  'Our MEP division designs and executes high-tension / low-tension electrical installations, HVAC systems, fire-fighting networks, and industrial plumbing. We hold all mandatory electrical contractor licences and partner with certified MEP consultants to deliver code-compliant, energy-efficient building services.',
  'HT/LT electrical panel installation\nPower distribution and earthing systems\nHVAC design and installation\nFire hydrant and sprinkler systems\nIndustrial plumbing and drainage\nCommissioning, testing and handover',
  4,
  'active'
),
(
  'Annual Maintenance Contracts (AMC)',
  'fas fa-tools',
  'Preventive and corrective maintenance contracts for buildings, plant machinery, and utility systems.',
  'Keep your assets running at peak performance with our structured AMC programmes. We offer scheduled preventive maintenance visits, 24×7 breakdown response, genuine spare-parts supply, and detailed service reports—covering civil structures, electrical systems, HVAC units, water-treatment plants, and DG sets.',
  'Customised maintenance schedules\nDedicated site maintenance team\n24×7 emergency breakdown response\nGenuine spare-parts supply chain\nMonthly service reports with photographic evidence\nCompliance with OEM guidelines',
  5,
  'active'
);

-- -----------------------------------------------------------------------------
-- items_catalog  (5 sample items)
-- -----------------------------------------------------------------------------
INSERT INTO `items_catalog`
  (`item_name`, `description`, `hsn_sac_code`, `unit`, `default_rate`, `gst_rate`, `item_type`, `status`)
VALUES
(
  'OPC 53 Grade Cement (50 kg bag)',
  'Ordinary Portland Cement, 53-grade, as per IS:12269, suitable for high-strength concrete mixes.',
  '25232910',
  'Nos',
  420.00,
  28.00,
  'product',
  'active'
),
(
  'Fe-500 TMT Steel Bars (12mm)',
  'High-strength Thermo-Mechanically Treated rebars, Fe-500 grade as per IS:1786, in 12 mm dia.',
  '72142000',
  'Kg',
  68.00,
  18.00,
  'product',
  'active'
),
(
  'Structural Construction Work',
  'Labour and material charges for RCC structural construction work including formwork, reinforcement, and concrete.',
  '995411',
  'Sq.Ft',
  1850.00,
  18.00,
  'service',
  'active'
),
(
  'Project Management Services',
  'Professional project management and site supervision services billed on a monthly retainer.',
  '998311',
  'Hrs',
  2500.00,
  18.00,
  'service',
  'active'
),
(
  'HDPE Pipe (110mm dia, PN-10)',
  'High-Density Polyethylene pressure pipe, 110 mm OD, PN-10, as per IS:4984, for water supply lines.',
  '39172390',
  'Mtr',
  310.00,
  12.00,
  'product',
  'active'
);

-- =============================================================================
-- END OF SCHEMA
-- =============================================================================
