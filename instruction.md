Master Website & Admin Panel Development Prompt
Role & Objective:
Act as a Senior Full-Stack Web Architect and UI/UX Designer. Build a complete, production-ready, fully functional corporate website and integrated Admin/ERP Panel for Bhagirathi Enterprises, using the brand identity from the provided logo (featuring Himalayan mountain peaks, sacred flowing river waves, deep navy blue #0B2239, emerald/river teal #0D8A72, sacred gold #D4AF37, crisp white #FFFFFF, and warm off-white #FAF9F6 accents, paired with a classic serif display font for headings and clean sans-serif for body text).

Recommended Tech Stack:

Frontend: HTML5, CSS3, Bootstrap 5 / Tailwind CSS, JavaScript (ES6+), Chart.js (for admin analytics), DataTables (for server-side/searchable records), and html2pdf.js / jsPDF (for instant PDF generation).

Backend & Database: PHP (CodeIgniter 4 / Laravel) or Node.js with MySQL relational database. Ensure clean MVC architecture, prepared SQL statements, and secure session-based authentication.

PART 1: PUBLIC-FACING WEBSITE (Unique, High-Converting Landing Page & Pages)
Design Aesthetic & UX:

Incorporate subtle, flowing SVG wave dividers and geometric mountain silhouettes inspired by the Bhagirathi Enterprises logo.

Use smooth scroll animations, sticky glassmorphism navigation bar, and a cohesive Deep Navy, Teal, and Gold palette.

Fully responsive across desktop, tablet, and mobile devices, with a floating WhatsApp quick-inquiry button.

Required Public Sections & Features:

Header & Navigation:

Displays the Bhagirathi Enterprises logo (logo.png) on the left.

Navigation links: Home, About Us, Services, Projects / What We Have Done, Gallery, Company Details, Contact Us, plus a CTA button: "Request a Quote" (opens an interactive inquiry modal that saves directly to the Admin Panel's Leads database).

Hero Section (Unique Split/Asymmetric Design):

Headline: "Rooted in Purity & Heritage. Engineered for Modern Excellence."

Subheadline highlighting reliability, quality execution, and end-to-end enterprise solutions.

Dual CTAs: "Explore Our Services" and "Get Instant Estimate".

Visual: Dynamic layered illustration/parallax banner blending corporate infrastructure with subtle golden wave accents.

About Us & Core Values:

Company story, mission, vision, and commitment to transparency and timely delivery.

Interactive animated counters (e.g., Projects Completed, Satisfied Clients, Years of Excellence, Quality Assurance 100%).

What Services We Provide (Dynamic from DB):

Clean, modern cards with gold hover borders, custom icons, service descriptions, key deliverables, and a "Inquire Now" button pre-selecting that service in the contact form.

What We Have Done (Portfolio & Case Studies):

Filterable project showcase (All, Completed, Ongoing) displaying client names, project scope, completion dates, key outcomes, and before/after or execution highlights.

Interactive Gallery:

Masonry grid with category tabs (Operations, Completed Sites, Events, Team & Infrastructure) and a full-screen lightbox image viewer. All images dynamically fetched from the Admin Panel.

Official Company Details & Compliance Block:

Dedicated trust section displaying Registered Office Address, GSTIN, PAN, MSME/Udyam Registration Number, CIN/Registration No., Working Hours, and Official Bank Details for B2B verification.

Contact Us & Interactive Map:

Working inquiry form (Name, Company Name, Phone, Email, Service Required, Message) with backend validation, storing leads directly into the Admin Panel.

Embedded Google Map, direct click-to-call phone numbers, and official email links.

Footer:

Logo, quick links, service links, statutory compliance summary, social media links, and a discreet "Admin Login" link.

PART 2: SECURE ADMIN PANEL & GST BILLING / QUOTATION ERP
Authentication & Security:

Role-based login system (/admin) with password hashing (bcrypt), CSRF protection, and password reset functionality.

Admin Modules & Features:

Executive Dashboard:

KPI Cards: Total Revenue (Paid Bills), Pending Payments, Total Quotations Sent, Conversion Rate, and New Website Inquiries.

Monthly Revenue & GST Collection bar/line chart.

Recent invoices, pending quotations, and latest contact form leads.

Company Profile & Master Settings:

Form to update Bhagirathi Enterprises' logo, address, state & state code (crucial for GST logic), GSTIN, PAN, Bank Account details, UPI QR code image, authorized signatory stamp/signature image, and default Terms & Conditions.

Client / Party Master (CRM):

Add, edit, search, and store client records: Client/Business Name, Contact Person, Phone, Email, Billing Address, Shipping Address, State & State Code, and Client GSTIN (auto-validates 15-character GST format).

Product / Service Catalog Master:

Store reusable items/services with Item Name, Description, HSN/SAC Code, Unit (Nos, Kg, Sq.Ft, Hrs, Set), Default Rate, and Default GST Slab (0%, 5%, 12%, 18%, 28%).

Quotation Generator (with One-Click Convert to Invoice):

Auto-generates sequential Quotation Numbers (e.g., BE/QTN/2026-27/001).

Select existing client or add new client inline; set Quotation Date, Valid Until Date, and Subject.

Dynamic line-item table: Add/remove rows, select from catalog or type custom item, enter HSN/SAC, Qty, Rate, Discount (%), and GST %.

Automatic GST Calculation Engine:

Compares Bhagirathi Enterprises' State Code with the Client's Place of Supply State Code.

Intra-State (Same State): Automatically splits GST into CGST (50%) + SGST (50%).

Inter-State (Different State): Automatically applies IGST (100%).

Displays Subtotal, Total Discount, Taxable Value, CGST, SGST, IGST, Round-Off, Grand Total (in figures and Amount in Words e.g., "Rupees Forty-Five Thousand Only").

Actions: Save Draft, Preview Branded PDF (with Bhagirathi logo & gold/navy header), Print, Download PDF, Share via WhatsApp/Email, and "Convert to Tax Invoice" with one click.

GST Tax Invoice & Billing Module:

Auto-generates sequential Tax Invoice Numbers (e.g., BE/INV/2026-27/001) + optional E-Way Bill / PO Number / Vehicle No. fields.

Same dynamic line-item & automatic CGST/SGST/IGST calculation engine as Quotations.

Payment Tracking: Mark invoices as Unpaid, Partially Paid, or Paid; log payment date, mode (NEFT/RTGS, UPI, Cheque, Cash), and transaction reference ID; auto-calculates Balance Due.

GST Summary Report: Exportable monthly/quarterly GSTR-1 style CSV/Excel summary showing B2B vs. B2C taxable amounts and tax breakdowns.

Website Content Management System (CMS):

Services Manager: Add/edit/reorder services shown on the landing page.

Projects ("What We Have Done") Manager: Upload project photos, descriptions, client names, and status.

Gallery Manager: Multi-image upload with category tagging and delete options.

Leads / Inquiries Inbox: View contact form submissions, update status (New, Contacted, Quoted, Closed), and convert a lead directly into a Client or Quotation.

PART 3: DATABASE SCHEMA REQUIREMENTS
Design normalized SQL tables for: admins, company_settings, clients, items_catalog, quotations, quotation_items, invoices, invoice_items, payments, services, projects, gallery, and inquiries.

Deliverable Instructions:
Provide the complete database SQL schema first, followed by clean, well-commented, modular code for the public landing page, the admin dashboard, the dynamic JS GST calculator & PDF invoice template, and backend CRUD controllers.