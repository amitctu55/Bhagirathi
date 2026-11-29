<?php
/**
 * cms-content.php — Dynamic Frontend Page Content & Audit Helper
 * Bhagirathi Enterprises
 */

if (!defined('BASE_URL')) {
    http_response_code(403);
    exit('Direct access not permitted.');
}

/**
 * Default content for all editable public website sections.
 */
function get_cms_defaults(): array
{
    return [
        'hero' => [
            'brand_name'      => 'Bhagirathi Enterprises',
            'brand_sub'       => 'Varanasi, Uttar Pradesh',
            'eyebrow'         => 'Varanasi • Uttar Pradesh • Uttarakhand • North India',
            'headline'        => 'Reliable Execution Across Supply, Contracts, Catering, Events & Government Tenders.',
            'subheadline'     => 'Based in Varanasi, Uttar Pradesh, Bhagirathi Enterprises delivers dependable general & institutional supply, SLA-driven contract operations, hygienic catering, end-to-end event planning, and compliant government tender fulfillment across North India.',
            'cta_primary'     => 'Explore Our Services',
            'cta_secondary'   => 'Request Quote / Tender Estimate',
            'stats'           => [
                ['value' => '5',       'label' => 'Core Verticals'],
                ['value' => 'GST',     'label' => 'Compliant Billing'],
                ['value' => 'MSME',    'label' => 'Udyam Registered'],
                ['value' => 'UP & UK', 'label' => 'Regional Reach'],
            ],
            'floating_trusted_label' => 'Registered Entity',
            'floating_trusted_value' => 'Varanasi, Uttar Pradesh',
            'floating_badge_1'       => 'GST & MSME Compliant ✓',
            'floating_badge_2'       => 'B2B & Govt. Ready ✓',
        ],
        'about' => [
            'eyebrow'     => 'About Bhagirathi Enterprises',
            'heading'     => 'Built on Reliability. Committed to Compliance & Execution.',
            'story_p1'    => 'Headquartered at Sarnath, Varanasi (Uttar Pradesh), Bhagirathi Enterprises is an MSME-registered, GST-compliant multi-service enterprise serving corporate clients, institutions, event organizers, and government departments across Uttar Pradesh, Uttarakhand, and North India.',
            'story_p2'    => 'Our operations span five focused verticals—General & Institutional Supply, Contract Work, Catering, Event Planning, and Government Tender Fulfillment—backed by transparent documentation, clear rate agreements, and disciplined on-ground execution.',
            'metrics'     => [
                ['value' => '5',      'label' => 'Service Verticals'],
                ['value' => '100%',   'label' => 'GST & MSME Compliant'],
                ['value' => '6 Days', 'label' => 'Mon–Sat Support'],
                ['value' => 'B2B',    'label' => '& Govt. Procurement'],
            ],
            'pillars'     => [
                ['title' => 'Statutory & Billing Transparency', 'desc' => 'Verified GSTIN, PAN, and MSME/Udyam registration with clean Work Order, Quotation, and Tax Invoice documentation.'],
                ['title' => 'Dependable Regional Logistics',     'desc' => 'Coordinated procurement, vendor management, and on-schedule delivery across Varanasi, UP, Uttarakhand, and North India.'],
                ['title' => 'End-to-End Accountability',        'desc' => 'Single-point coordination from initial rate agreement or tender bid through execution, handover, and final billing.'],
            ],
        ],
        'headers' => [
            'services_eyebrow'  => 'Core Services',
            'services_title'    => 'Five Integrated Business Verticals',
            'services_subtitle' => 'Practical, compliant, and scalable solutions for corporate buyers, institutions, event hosts, and government procurement teams.',
            'projects_eyebrow'  => 'Track Record',
            'projects_title'    => 'Past & Ongoing Work',
            'projects_subtitle' => 'Representative engagements across Supply, Contract Work, Catering, Event Planning, and Government Tender fulfillment.',
            'gallery_eyebrow'   => 'Our Work in Pictures',
            'gallery_title'     => 'Operations & Event Gallery',
            'gallery_subtitle'  => 'Snapshots across supply logistics, contract operations, catering setups, event execution, and institutional programs.',
            'company_eyebrow'   => 'Trust & Compliance',
            'company_title'     => 'Official Company & Bank Details',
            'company_subtitle'  => 'Verified statutory registrations and official banking coordinates for B2B vendor onboarding and government procurement.',
            'contact_eyebrow'   => 'Get In Touch',
            'contact_title'     => 'Contact & Enquiry Desk',
            'contact_subtitle'  => 'Reach out for supply rates, contract proposals, catering bookings, event planning, or tender enquiries.',
        ],
        'contact' => [
            'form_title'     => 'Send a Project, Event, or Tender Enquiry',
            'form_subtitle'  => 'Share your requirements and our Varanasi team will respond during working hours (Mon–Sat, 09:00 AM – 06:00 PM).',
            'quote_btn_text' => 'Request a Quote',
        ],
        'footer' => [
            'tagline'    => 'Supply • Contracts • Catering • Events • Govt. Tenders',
            'bio'        => 'Varanasi-based MSME & GST-compliant enterprise delivering Supply, Contract Work, Catering, Event Planning, and Government Tender execution across Uttar Pradesh, Uttarakhand, and North India.',
            'copyright'  => '© ' . date('Y') . ' Bhagirathi Enterprises. All rights reserved.',
            'privacy_note' => 'All engagements are governed by applicable Indian statutory, MSME, and GST regulations.',
        ],
    ];
}

/**
 * Fetch all site sections merged with defaults.
 *
 * @return array<string, array<string, mixed>>
 */
function get_site_sections(PDO $pdo): array
{
    $sections = get_cms_defaults();
    try {
        $rows = $pdo->query("SELECT section_key, content_json FROM site_sections")->fetchAll(PDO::FETCH_ASSOC);
        foreach ($rows as $row) {
            $key = $row['section_key'];
            $decoded = json_decode((string)$row['content_json'], true);
            if (is_array($decoded) && isset($sections[$key])) {
                $sections[$key] = array_replace($sections[$key], $decoded);
            }
        }
    } catch (PDOException $e) {
        error_log('[Bhagirathi CMS] get_site_sections failed: ' . $e->getMessage());
    }
    return $sections;
}

/**
 * Save a site section as utf8mb4 JSON and record an audit log entry.
 */
function save_site_section(PDO $pdo, string $sectionKey, array $data, array $admin, string $summary): void
{
    $json      = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    $adminId   = (int)($admin['id'] ?? 0) ?: null;
    $adminName = (string)($admin['full_name'] ?: ($admin['username'] ?? 'Admin'));

    $pdo->prepare("
        INSERT INTO site_sections (section_key, content_json, updated_by, updated_by_name, updated_at)
        VALUES (?, ?, ?, ?, NOW())
        ON DUPLICATE KEY UPDATE
            content_json = VALUES(content_json),
            updated_by = VALUES(updated_by),
            updated_by_name = VALUES(updated_by_name),
            updated_at = NOW()
    ")->execute([$sectionKey, $json, $adminId, $adminName]);

    $pdo->prepare("INSERT INTO cms_audit_logs (admin_id, admin_name, section_key, summary, created_at) VALUES (?, ?, ?, ?, NOW())")
        ->execute([$adminId, $adminName, $sectionKey, $summary]);
}
