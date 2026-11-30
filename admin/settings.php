<?php
require_once 'auth.php';
$pdo = get_pdo();

$success = '';
$error   = '';

// ── POST: Save settings or delete uploaded asset ───────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $deleteCol = $_POST['delete_asset'] ?? '';
    $allowedAssetCols = ['logo_path', 'upi_qr_path', 'signature_path', 'stamp_path'];
    if ($deleteCol !== '' && in_array($deleteCol, $allowedAssetCols, true)) {
        $stmt = $pdo->prepare("SELECT `$deleteCol` FROM company_settings WHERE id = 1");
        $stmt->execute();
        $oldPath = (string)($stmt->fetchColumn() ?: '');
        if ($oldPath !== '') {
            $baseDir  = realpath(dirname(__DIR__));
            $fullPath = realpath(dirname(__DIR__) . '/' . ltrim($oldPath, '/'));
            if ($baseDir && $fullPath && str_starts_with($fullPath, $baseDir) && is_file($fullPath)) {
                @unlink($fullPath);
            }
        }
        $pdo->prepare("UPDATE company_settings SET `$deleteCol` = NULL, updated_at = NOW() WHERE id = 1")->execute();
        $success = 'Image removed successfully.';
    } else {
    $tab = $_POST['tab'] ?? 'general';

    if ($tab === 'general') {
        $fields = ['company_name','tagline','address','city','state','state_code','pincode',
                   'gstin','pan','msme_number','cin','phone','email','website','working_hours','financial_year'];
        $updates = [];
        foreach ($fields as $f) {
            $updates[] = "`$f`=?";
        }
        $vals = array_map(fn($f) => sanitize_input($_POST[$f] ?? ''), $fields);

        // Handle logo upload
        if (!empty($_FILES['logo']['name']) && $_FILES['logo']['error'] === UPLOAD_ERR_OK) {
            $ext = validate_uploaded_image($_FILES['logo']['tmp_name'], $_FILES['logo']['name'], (int)$_FILES['logo']['size']);
            if (!$ext) { $error = 'Invalid logo format (use PNG, JPG, WEBP, or GIF up to 5MB)'; }
            else {
                $dir = dirname(__DIR__).'/assets/images';
                ensure_upload_dir($dir);
                $fname = 'logo_' . time() . '.' . $ext;
                if (move_uploaded_file($_FILES['logo']['tmp_name'], $dir.'/'.$fname)) {
                    $updates[] = '`logo_path`=?';
                    $vals[]    = 'assets/images/'.$fname;
                }
            }
        }

        if (!$error) {
            $pdo->prepare("UPDATE company_settings SET ".implode(',',$updates).",updated_at=NOW() WHERE id=1")
                ->execute($vals);
            $success = 'Company information saved successfully.';
        }
    }

    if ($tab === 'bank') {
        $fields = ['bank_name','account_number','ifsc','branch','upi_id'];
        $updates = array_map(fn($f) => "`$f`=?", $fields);
        $vals    = array_map(fn($f) => sanitize_input($_POST[$f] ?? ''), $fields);

        if (!empty($_FILES['upi_qr']['name']) && $_FILES['upi_qr']['error'] === UPLOAD_ERR_OK) {
            $ext = validate_uploaded_image($_FILES['upi_qr']['tmp_name'], $_FILES['upi_qr']['name'], (int)$_FILES['upi_qr']['size']);
            if ($ext) {
                $dir = dirname(__DIR__).'/uploads/qr';
                ensure_upload_dir($dir);
                $fname = 'upi_qr_'.time().'.'.$ext;
                if (move_uploaded_file($_FILES['upi_qr']['tmp_name'], $dir.'/'.$fname)) {
                    $updates[] = '`upi_qr_path`=?';
                    $vals[]    = 'uploads/qr/'.$fname;
                }
            }
        }

        $pdo->prepare("UPDATE company_settings SET ".implode(',',$updates).",updated_at=NOW() WHERE id=1")->execute($vals);
        $success = 'Bank details saved.';
    }

    if ($tab === 'pdf') {
        $fields  = ['invoice_prefix','quotation_prefix','terms_conditions'];
        $updates = array_map(fn($f) => "`$f`=?", $fields);
        $vals    = array_map(fn($f) => sanitize_input($_POST[$f] ?? ''), $fields);

        foreach (['signature_path'=>'signature','stamp_path'=>'stamp'] as $dbCol=>$fileKey) {
            if (!empty($_FILES[$fileKey]['name']) && $_FILES[$fileKey]['error'] === UPLOAD_ERR_OK) {
                $ext = validate_uploaded_image($_FILES[$fileKey]['tmp_name'], $_FILES[$fileKey]['name'], (int)$_FILES[$fileKey]['size']);
                if ($ext) {
                    $dir = dirname(__DIR__).'/uploads/signatures';
                    ensure_upload_dir($dir);
                    $fname = $fileKey.'_'.time().'.'.$ext;
                    if (move_uploaded_file($_FILES[$fileKey]['tmp_name'], $dir.'/'.$fname)) {
                        $updates[] = "`$dbCol`=?";
                        $vals[]    = 'uploads/signatures/'.$fname;
                    }
                }
            }
        }

        $pdo->prepare("UPDATE company_settings SET ".implode(',',$updates).",updated_at=NOW() WHERE id=1")->execute($vals);
        $success = 'PDF settings saved.';
    }

    if ($tab === 'security') {
        $current = sanitize_input($_POST['current_password'] ?? '');
        $new     = $_POST['new_password'] ?? '';
        $confirm = $_POST['confirm_password'] ?? '';

        if (!password_verify($current, $currentAdmin['password'])) {
            $error = 'Current password is incorrect.';
        } elseif (strlen($new) < 8) {
            $error = 'New password must be at least 8 characters.';
        } elseif ($new !== $confirm) {
            $error = 'Passwords do not match.';
        } else {
            $hash = password_hash($new, PASSWORD_BCRYPT, ['cost'=>12]);
            $pdo->prepare("UPDATE admins SET password=? WHERE id=?")->execute([$hash,$currentAdmin['id']]);
            $success = 'Password changed successfully.';
        }
    }
    }
}

// ── Load current settings ──────────────────────────────────────
$cs = $pdo->query("SELECT * FROM company_settings WHERE id=1")->fetch() ?? [];

// Indian state codes
$stateCodes = [
    '01'=>'Jammu & Kashmir','02'=>'Himachal Pradesh','03'=>'Punjab','04'=>'Chandigarh',
    '05'=>'Uttarakhand','06'=>'Haryana','07'=>'Delhi','08'=>'Rajasthan','09'=>'Uttar Pradesh',
    '10'=>'Bihar','11'=>'Sikkim','12'=>'Arunachal Pradesh','13'=>'Nagaland','14'=>'Manipur',
    '15'=>'Mizoram','16'=>'Tripura','17'=>'Meghalaya','18'=>'Assam','19'=>'West Bengal',
    '20'=>'Jharkhand','21'=>'Odisha','22'=>'Chhattisgarh','23'=>'Madhya Pradesh',
    '24'=>'Gujarat','26'=>'Daman & Diu','27'=>'Maharashtra','28'=>'Andhra Pradesh',
    '29'=>'Karnataka','30'=>'Goa','31'=>'Lakshadweep','32'=>'Kerala','33'=>'Tamil Nadu',
    '34'=>'Puducherry','35'=>'Andaman & Nicobar','36'=>'Telangana','37'=>'Andhra Pradesh (New)',
    '38'=>'Ladakh','97'=>'Other Territory','99'=>'Centre Jurisdiction'
];
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Company Settings | Bhagirathi Admin</title>
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=Playfair+Display:wght@700&display=swap" rel="stylesheet">
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
<link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css" rel="stylesheet">
<link href="assets/css/admin.css" rel="stylesheet">
</head>
<body>
<div class="admin-wrapper">
<?php include 'partials/sidebar.php'; ?>
<div class="admin-main">
<div class="admin-topbar">
  <button class="btn-action view me-2 d-lg-none" id="sidebarToggle"><i class="fas fa-bars"></i></button>
  <div class="topbar-title">Company Profile & Settings</div>
</div>
<div class="admin-content">
  <?php if ($success): ?>
  <div class="alert alert-success alert-dismissible fade show"><i class="fas fa-check-circle me-2"></i><?= $success ?><button class="btn-close" data-bs-dismiss="alert"></button></div>
  <?php endif; ?>
  <?php if ($error): ?>
  <div class="alert alert-danger alert-dismissible fade show"><i class="fas fa-exclamation-circle me-2"></i><?= $error ?><button class="btn-close" data-bs-dismiss="alert"></button></div>
  <?php endif; ?>

  <!-- Tabs -->
  <ul class="nav nav-tabs mb-4" id="settingsTabs">
    <li class="nav-item"><a class="nav-link active" data-bs-toggle="tab" href="#general"><i class="fas fa-building me-1"></i>General Info</a></li>
    <li class="nav-item"><a class="nav-link" data-bs-toggle="tab" href="#bank"><i class="fas fa-university me-1"></i>Bank Details</a></li>
    <li class="nav-item"><a class="nav-link" data-bs-toggle="tab" href="#pdf"><i class="fas fa-file-pdf me-1"></i>PDF Settings</a></li>
    <li class="nav-item"><a class="nav-link" data-bs-toggle="tab" href="#security"><i class="fas fa-lock me-1"></i>Security</a></li>
  </ul>

  <div class="tab-content">

    <!-- GENERAL INFO -->
    <div class="tab-pane fade show active" id="general">
      <form method="POST" enctype="multipart/form-data">
        <input type="hidden" name="tab" value="general">
        <div class="row g-4">
          <div class="col-lg-8">
            <div class="form-section">
              <div class="form-section-title"><i class="fas fa-id-card"></i> Company Information</div>
              <div class="row g-3">
                <div class="col-md-8">
                  <label class="admin-form-label">Company Name</label>
                  <input type="text" name="company_name" class="admin-form-control" value="<?= htmlspecialchars($cs['company_name']??'Bhagirathi Enterprises') ?>">
                </div>
                <div class="col-md-4">
                  <label class="admin-form-label">Tagline</label>
                  <input type="text" name="tagline" class="admin-form-control" value="<?= htmlspecialchars($cs['tagline']??'') ?>">
                </div>
                <div class="col-12">
                  <label class="admin-form-label">Address</label>
                  <textarea name="address" class="admin-form-control" rows="2"><?= htmlspecialchars($cs['address']??'') ?></textarea>
                </div>
                <div class="col-md-4">
                  <label class="admin-form-label">City</label>
                  <input type="text" name="city" class="admin-form-control" value="<?= htmlspecialchars($cs['city']??'Dehradun') ?>">
                </div>
                <div class="col-md-4">
                  <label class="admin-form-label">State</label>
                  <select name="state" class="admin-form-control">
                    <?php foreach ($stateCodes as $code=>$name): ?>
                    <option value="<?= $name ?>" <?= ($cs['state']??'')===$name?'selected':'' ?>><?= $name ?></option>
                    <?php endforeach; ?>
                  </select>
                </div>
                <div class="col-md-2">
                  <label class="admin-form-label">State Code</label>
                  <select name="state_code" class="admin-form-control">
                    <?php foreach ($stateCodes as $code=>$name): ?>
                    <option value="<?= $code ?>" <?= ($cs['state_code']??'05')===$code?'selected':'' ?>><?= $code ?> — <?= substr($name,0,15) ?></option>
                    <?php endforeach; ?>
                  </select>
                </div>
                <div class="col-md-2">
                  <label class="admin-form-label">Pincode</label>
                  <input type="text" name="pincode" class="admin-form-control" value="<?= htmlspecialchars($cs['pincode']??'') ?>">
                </div>
              </div>
            </div>

            <div class="form-section">
              <div class="form-section-title"><i class="fas fa-certificate"></i> Statutory Details</div>
              <div class="row g-3">
                <div class="col-md-6">
                  <label class="admin-form-label">GSTIN</label>
                  <input type="text" name="gstin" class="admin-form-control" value="<?= htmlspecialchars($cs['gstin']??'') ?>" maxlength="15" placeholder="15-digit GSTIN">
                </div>
                <div class="col-md-6">
                  <label class="admin-form-label">PAN</label>
                  <input type="text" name="pan" class="admin-form-control" value="<?= htmlspecialchars($cs['pan']??'') ?>" maxlength="10" placeholder="XXXXX1234X">
                </div>
                <div class="col-md-6">
                  <label class="admin-form-label">MSME / Udyam No.</label>
                  <input type="text" name="msme_number" class="admin-form-control" value="<?= htmlspecialchars($cs['msme_number']??'') ?>">
                </div>
                <div class="col-md-6">
                  <label class="admin-form-label">CIN / Registration No.</label>
                  <input type="text" name="cin" class="admin-form-control" value="<?= htmlspecialchars($cs['cin']??'') ?>">
                </div>
                <div class="col-md-4">
                  <label class="admin-form-label">Financial Year</label>
                  <input type="text" name="financial_year" class="admin-form-control" value="<?= htmlspecialchars($cs['financial_year']??'2026-27') ?>" placeholder="2026-27">
                </div>
                <div class="col-md-4">
                  <label class="admin-form-label">Phone</label>
                  <input type="text" name="phone" class="admin-form-control" value="<?= htmlspecialchars($cs['phone']??'') ?>">
                </div>
                <div class="col-md-4">
                  <label class="admin-form-label">Working Hours</label>
                  <input type="text" name="working_hours" class="admin-form-control" value="<?= htmlspecialchars($cs['working_hours']??'Mon–Sat: 9am–6pm') ?>">
                </div>
                <div class="col-md-6">
                  <label class="admin-form-label">Email</label>
                  <input type="email" name="email" class="admin-form-control" value="<?= htmlspecialchars($cs['email']??'') ?>">
                </div>
                <div class="col-md-6">
                  <label class="admin-form-label">Website</label>
                  <input type="url" name="website" class="admin-form-control" value="<?= htmlspecialchars($cs['website']??'') ?>" placeholder="https://...">
                </div>
              </div>
            </div>
          </div>

          <div class="col-lg-4">
            <div class="form-section">
              <div class="form-section-title"><i class="fas fa-image"></i> Company Logo</div>
              <?php if (!empty($cs['logo_path'])): ?>
              <div class="d-flex align-items-center gap-2 mb-3">
                <img src="../<?= htmlspecialchars($cs['logo_path']) ?>" alt="Logo" class="rounded border p-1" style="max-height:80px;">
                <button type="submit" name="delete_asset" value="logo_path" formnovalidate class="btn-action delete" title="Delete Logo" onclick="return confirm('Delete Company Logo?')">
                  <i class="fas fa-trash"></i>
                </button>
              </div>
              <?php endif; ?>
              <input type="file" name="logo" class="admin-form-control" accept=".png,.jpg,.jpeg,.svg,.webp">
              <small class="text-muted">PNG/JPG/SVG, max 2MB</small>
            </div>
          </div>
        </div>

        <div class="d-flex gap-2 mt-2">
          <button type="submit" class="btn-admin-primary"><i class="fas fa-save me-1"></i>Save General Info</button>
        </div>
      </form>
    </div>

    <!-- BANK DETAILS -->
    <div class="tab-pane fade" id="bank">
      <form method="POST" enctype="multipart/form-data">
        <input type="hidden" name="tab" value="bank">
        <div class="row g-4">
          <div class="col-lg-8">
            <div class="form-section">
              <div class="form-section-title"><i class="fas fa-university"></i> Bank Account Details</div>
              <div class="row g-3">
                <div class="col-md-6">
                  <label class="admin-form-label">Bank Name</label>
                  <input type="text" name="bank_name" class="admin-form-control" value="<?= htmlspecialchars($cs['bank_name']??'') ?>">
                </div>
                <div class="col-md-6">
                  <label class="admin-form-label">Account Number</label>
                  <input type="text" name="account_number" class="admin-form-control" value="<?= htmlspecialchars($cs['account_number']??'') ?>">
                </div>
                <div class="col-md-4">
                  <label class="admin-form-label">IFSC Code</label>
                  <input type="text" name="ifsc" class="admin-form-control" value="<?= htmlspecialchars($cs['ifsc']??'') ?>" maxlength="11">
                </div>
                <div class="col-md-4">
                  <label class="admin-form-label">Branch</label>
                  <input type="text" name="branch" class="admin-form-control" value="<?= htmlspecialchars($cs['branch']??'') ?>">
                </div>
                <div class="col-md-4">
                  <label class="admin-form-label">UPI ID</label>
                  <input type="text" name="upi_id" class="admin-form-control" value="<?= htmlspecialchars($cs['upi_id']??'') ?>" placeholder="yourname@bank">
                </div>
              </div>
            </div>
          </div>
          <div class="col-lg-4">
            <div class="form-section">
              <div class="form-section-title"><i class="fas fa-qrcode"></i> UPI QR Code</div>
              <?php if (!empty($cs['upi_qr_path'])): ?>
              <div class="d-flex align-items-center gap-2 mb-2">
                <img src="../<?= htmlspecialchars($cs['upi_qr_path']) ?>" alt="UPI QR" class="rounded border p-1" style="max-height:120px;">
                <button type="submit" name="delete_asset" value="upi_qr_path" formnovalidate class="btn-action delete" title="Delete UPI QR" onclick="return confirm('Delete UPI QR Code?')">
                  <i class="fas fa-trash"></i>
                </button>
              </div>
              <?php endif; ?>
              <input type="file" name="upi_qr" class="admin-form-control" accept=".png,.jpg,.jpeg">
            </div>
          </div>
        </div>
        <button type="submit" class="btn-admin-primary mt-2"><i class="fas fa-save me-1"></i>Save Bank Details</button>
      </form>
    </div>

    <!-- PDF SETTINGS -->
    <div class="tab-pane fade" id="pdf">
      <form method="POST" enctype="multipart/form-data">
        <input type="hidden" name="tab" value="pdf">
        <div class="row g-4">
          <div class="col-lg-8">
            <div class="form-section">
              <div class="form-section-title"><i class="fas fa-cog"></i> Document Numbering</div>
              <div class="row g-3">
                <div class="col-md-6">
                  <label class="admin-form-label">Invoice Prefix</label>
                  <input type="text" name="invoice_prefix" class="admin-form-control" value="<?= htmlspecialchars($cs['invoice_prefix']??'BE/INV') ?>" placeholder="BE/INV">
                  <small class="text-muted">Will generate: BE/INV/2026-27/001</small>
                </div>
                <div class="col-md-6">
                  <label class="admin-form-label">Quotation Prefix</label>
                  <input type="text" name="quotation_prefix" class="admin-form-control" value="<?= htmlspecialchars($cs['quotation_prefix']??'BE/QTN') ?>" placeholder="BE/QTN">
                  <small class="text-muted">Will generate: BE/QTN/2026-27/001</small>
                </div>
                <div class="col-12">
                  <label class="admin-form-label">Default Terms & Conditions</label>
                  <textarea name="terms_conditions" class="admin-form-control" rows="6" placeholder="1. Payment due within 30 days..."><?= htmlspecialchars($cs['terms_conditions']??'') ?></textarea>
                </div>
              </div>
            </div>
          </div>
          <div class="col-lg-4">
            <div class="form-section">
              <div class="form-section-title"><i class="fas fa-signature"></i> Signature & Stamp</div>
              <div class="mb-3">
                <label class="admin-form-label">Authorized Signature</label>
                <?php if (!empty($cs['signature_path'])): ?>
                <div class="d-flex align-items-center gap-2 mb-2">
                  <img src="../<?= htmlspecialchars($cs['signature_path']) ?>" alt="Signature" class="rounded border p-1" style="max-height:60px;">
                  <button type="submit" name="delete_asset" value="signature_path" formnovalidate class="btn-action delete" title="Delete Signature" onclick="return confirm('Delete Authorized Signature?')">
                    <i class="fas fa-trash"></i>
                  </button>
                </div>
                <?php endif; ?>
                <input type="file" name="signature" class="admin-form-control" accept=".png,.jpg,.jpeg">
              </div>
              <div>
                <label class="admin-form-label">Company Stamp</label>
                <?php if (!empty($cs['stamp_path'])): ?>
                <div class="d-flex align-items-center gap-2 mb-2">
                  <img src="../<?= htmlspecialchars($cs['stamp_path']) ?>" alt="Stamp" class="rounded border p-1" style="max-height:80px;">
                  <button type="submit" name="delete_asset" value="stamp_path" formnovalidate class="btn-action delete" title="Delete Stamp" onclick="return confirm('Delete Company Stamp?')">
                    <i class="fas fa-trash"></i>
                  </button>
                </div>
                <?php endif; ?>
                <input type="file" name="stamp" class="admin-form-control" accept=".png,.jpg,.jpeg">
              </div>
            </div>
          </div>
        </div>
        <button type="submit" class="btn-admin-primary mt-2"><i class="fas fa-save me-1"></i>Save PDF Settings</button>
      </form>
    </div>

    <!-- SECURITY -->
    <div class="tab-pane fade" id="security">
      <div class="row justify-content-center">
        <div class="col-lg-5">
          <div class="form-section">
            <div class="form-section-title"><i class="fas fa-lock"></i> Change Password</div>
            <form method="POST">
              <input type="hidden" name="tab" value="security">
              <div class="mb-3">
                <label class="admin-form-label">Current Password</label>
                <input type="password" name="current_password" class="admin-form-control" required>
              </div>
              <div class="mb-3">
                <label class="admin-form-label">New Password</label>
                <input type="password" name="new_password" class="admin-form-control" minlength="8" required>
                <small class="text-muted">Min 8 characters</small>
              </div>
              <div class="mb-4">
                <label class="admin-form-label">Confirm New Password</label>
                <input type="password" name="confirm_password" class="admin-form-control" required>
              </div>
              <button type="submit" class="btn-admin-primary w-100"><i class="fas fa-key me-1"></i>Update Password</button>
            </form>
          </div>
        </div>
      </div>
    </div>

  </div><!-- /tab-content -->
</div>
</div>
</div>
<script src="https://code.jquery.com/jquery-3.7.1.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
<script>
$('#sidebarToggle').on('click',function(){ $('.admin-sidebar').toggleClass('open'); });
// Auto-sync state_code when state changes
$('select[name=state]').on('change',function(){
    const map = <?= json_encode(array_flip($stateCodes)) ?>;
    const code = map[$(this).val()] || '';
    if(code) $('select[name=state_code]').val(code);
});
</script>
</body></html>
