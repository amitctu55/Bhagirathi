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
            'brand_sub'       => 'Est. Excellence',
            'eyebrow'         => 'Enterprise Solutions | Uttarakhand',
            'headline'        => 'Rooted in Purity & Heritage. Engineered for Modern Excellence.',
            'subheadline'     => 'Trusted partner for infrastructure supply, civil execution, project management, and statutory compliance across Uttarakhand & North India.',
            'cta_primary'     => 'Explore Our Services',
            'cta_secondary'   => 'Get Instant Estimate',
            'stats'           => [
                ['value' => '150+', 'label' => 'Projects Done'],
                ['value' => '8+',   'label' => 'Years Active'],
                ['value' => '100%', 'label' => 'Quality'],
                ['value' => '50+',  'label' => 'Clients'],
            ],
            'floating_trusted_label' => 'Trusted by',
            'floating_trusted_value' => '50+ Corporations',
            'floating_badge_1'       => 'Quality Assured ✓',
            'floating_badge_2'       => 'ISO Quality Standards ✓',
        ],
        'about' => [
            'eyebrow'     => 'Our Story',
            'heading'     => 'Built on Values. Driven by Excellence.',
            'story_p1'    => 'Bhagirathi Enterprises draws inspiration from the sacred Bhagirathi river — symbolizing purity of intent, relentless momentum, and enduring strength. Founded with a vision to bridge traditional values with modern engineering precision, we deliver end-to-end enterprise solutions.',
            'story_p2'    => 'Headquartered in Uttarakhand, our multidisciplinary team brings deep domain expertise in infrastructure, procurement, compliance, and execution — consistently delivering projects on schedule and beyond expectations.',
            'metrics'     => [
                ['value' => '150+', 'label' => 'Projects Completed'],
                ['value' => '50+',  'label' => 'Happy Clients'],
                ['value' => '8+',   'label' => 'Years of Experience'],
                ['value' => '100%', 'label' => 'Client Satisfaction'],
            ],
            'pillars'     => [
                ['title' => 'Transparency & Integrity', 'desc' => 'Ethical business practices, clear documentation, and full statutory compliance on every engagement.'],
                ['title' => 'Timely Delivery',          'desc' => 'Milestone-driven execution ensuring every project meets schedule commitments without compromise.'],
                ['title' => 'Quality Assurance',        'desc' => 'Strict multi-stage inspection and ISO-aligned quality benchmarks across all materials and services.'],
            ],
        ],
        'headers' => [
            'services_eyebrow'  => 'What We Do',
            'services_title'    => 'Our Services',
            'services_subtitle' => 'Comprehensive Enterprise Solutions',
            'projects_eyebrow'  => 'Our Work',
            'projects_title'    => 'What We Have Done',
            'projects_subtitle' => 'A proven track record of delivering mission-critical infrastructure and enterprise projects across North India.',
            'gallery_eyebrow'   => 'Our Work in Pictures',
            'gallery_title'     => 'Gallery',
            'gallery_subtitle'  => 'Explore our on-site operations, completed projects, infrastructure, and team milestones.',
            'company_eyebrow'   => 'Trust & Compliance',
            'company_title'     => 'Official Company Details',
            'company_subtitle'  => 'Verify our statutory registrations, GST compliance, and official bank details for seamless B2B onboarding.',
            'contact_eyebrow'   => 'Get In Touch',
            'contact_title'     => 'Contact Us',
            'contact_subtitle'  => 'Have a project in mind or need a custom GST quotation? Reach out to our team today.',
        ],
        'contact' => [
            'form_title'     => 'Send Us a Message',
            'form_subtitle'  => 'Fill in your details and our team will respond within 24 hours.',
            'quote_btn_text' => 'Request a Quote',
        ],
        'footer' => [
            'tagline'    => 'Rooted in Purity & Heritage',
            'bio'        => 'Trusted enterprise partner for infrastructure supply, civil execution, project management, and full GST-compliant B2B services.',
            'copyright'  => '© ' . date('Y') . ' Bhagirathi Enterprises. All rights reserved.',
            'privacy_note' => 'All business transactions are governed by applicable Indian statutory & GST regulations.',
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
