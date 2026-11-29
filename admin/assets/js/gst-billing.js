/**
 * Bhagirathi Enterprises — GST Billing JS Engine
 * Handles: Dynamic line items, real-time GST calculation,
 *          Amount in Words, PDF generation, WhatsApp share
 */

'use strict';

/* ============================================================
   INDIAN NUMBER TO WORDS
   ============================================================ */
const NumberToWords = (() => {
  const ones  = ['', 'One', 'Two', 'Three', 'Four', 'Five', 'Six', 'Seven', 'Eight', 'Nine',
                 'Ten', 'Eleven', 'Twelve', 'Thirteen', 'Fourteen', 'Fifteen', 'Sixteen',
                 'Seventeen', 'Eighteen', 'Nineteen'];
  const tens  = ['', '', 'Twenty', 'Thirty', 'Forty', 'Fifty', 'Sixty', 'Seventy', 'Eighty', 'Ninety'];

  const convertBelow100 = n => {
    if (n < 20) return ones[n];
    return tens[Math.floor(n / 10)] + (n % 10 ? ' ' + ones[n % 10] : '');
  };

  const convertBelow1000 = n => {
    if (n < 100) return convertBelow100(n);
    return ones[Math.floor(n / 100)] + ' Hundred' + (n % 100 ? ' ' + convertBelow100(n % 100) : '');
  };

  const convert = n => {
    n = Math.floor(n);
    if (n === 0) return 'Zero';
    let result = '';
    if (n >= 10000000) { result += convertBelow1000(Math.floor(n / 10000000)) + ' Crore '; n %= 10000000; }
    if (n >= 100000)   { result += convertBelow1000(Math.floor(n / 100000))   + ' Lakh ';  n %= 100000; }
    if (n >= 1000)     { result += convertBelow1000(Math.floor(n / 1000))     + ' Thousand '; n %= 1000; }
    if (n > 0)         { result += convertBelow1000(n); }
    return result.trim();
  };

  return {
    toWords(amount) {
      amount = parseFloat(amount) || 0;
      const rupees = Math.floor(amount);
      const paise  = Math.round((amount - rupees) * 100);
      let result   = 'Rupees ' + convert(rupees);
      if (paise > 0) result += ' and ' + convert(paise) + ' Paise';
      return result + ' Only';
    }
  };
})();

/* ============================================================
   INDIAN CURRENCY FORMATTER
   ============================================================ */
const formatINR = amount => {
  amount = parseFloat(amount) || 0;
  return '₹' + amount.toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
};

/* ============================================================
   GST BILLING MODULE
   ============================================================ */
const GSTBilling = (() => {

  /* ---- STATE ---- */
  let sellerStateCode = '05'; // Default: Uttarakhand (from company settings)
  let buyerStateCode  = '';
  let rowCount        = 0;

  /* ---- DOM REFS ---- */
  const tbody        = () => document.getElementById('line-items-body');
  const addRowBtn    = () => document.getElementById('add-row-btn');
  const clientSelect = () => document.getElementById('client-select');
  const totalsEl     = id => document.getElementById(id);

  /* ---- ITEM CATALOG (populated from PHP/JSON) ---- */
  let itemCatalog = window.ITEM_CATALOG || [];

  /* ---- INITIALIZE ---- */
  const init = () => {
    sellerStateCode = document.getElementById('seller-state-code')?.value || '05';
    const posEl = document.getElementById('pos-state-code');
    if (posEl && posEl.value) {
      buyerStateCode = posEl.value;
    }

    // Add first blank row only if not pre-filling existing items
    if (!window.PREFILL_ITEMS || !window.PREFILL_ITEMS.length) {
      addRow();
    }

    // Add Row button
    addRowBtn()?.addEventListener('click', () => addRow());

    // Client change → update buyer state
    clientSelect()?.addEventListener('change', onClientChange);

    // Place of supply change → update buyer state
    posEl?.addEventListener('change', (e) => {
      buyerStateCode = e.target.value || '';
      recalcAll();
    });

    // Initial recalc
    recalcAll();

    // Setup PDF buttons
    document.getElementById('btn-preview-pdf')?.addEventListener('click', previewPDF);
    document.getElementById('btn-download-pdf')?.addEventListener('click', downloadPDF);
    document.getElementById('btn-whatsapp-share')?.addEventListener('click', shareWhatsApp);
    document.getElementById('btn-email-share')?.addEventListener('click', shareEmail);
  };

  /* ---- CLIENT CHANGE ---- */
  const onClientChange = (e) => {
    const opt = e.target.selectedOptions[0];
    buyerStateCode = opt?.dataset.stateCode || document.getElementById('pos-state-code')?.value || '';
    recalcAll();
  };

  /* ---- ADD LINE ITEM ROW ---- */
  const addRow = (prefill = null) => {
    if (prefill && typeof prefill === 'object' && prefill instanceof Event) {
      prefill = null;
    }
    rowCount++;
    const pName = prefill?.name ?? '';
    const pHsn  = prefill?.hsn ?? '';
    const pUnit = prefill?.unit ?? 'Nos';
    const pQty  = prefill?.qty !== undefined && prefill?.qty !== null ? parseFloat(prefill.qty) : 1;
    const pRate = prefill?.rate !== undefined && prefill?.rate !== null && prefill?.rate !== '' ? parseFloat(prefill.rate) : '';
    const pDisc = prefill?.discount !== undefined && prefill?.discount !== null ? parseFloat(prefill.discount) : 0;
    const pGst  = prefill?.gst_rate !== undefined && prefill?.gst_rate !== null ? String(parseFloat(prefill.gst_rate)) : '18';
    const pWoItemId = prefill?.wo_item_id ?? '';

    const tr = document.createElement('tr');
    tr.className = 'line-item-row';
    tr.dataset.row = rowCount;
    tr.innerHTML = `
      <td class="text-center" style="width:36px;">
        <span class="row-num text-muted" style="font-size:.8rem;">${rowCount}</span>
        <input type="hidden" name="items[${rowCount}][wo_item_id]" class="item-wo-id" value="${pWoItemId}">
      </td>
      <td style="min-width:200px;">
        <input type="text" name="items[${rowCount}][name]" 
               class="item-name-input admin-form-control" 
               placeholder="Item / Service name"
               list="item-catalog-list" autocomplete="off">
      </td>
      <td style="width:90px;">
        <input type="text" name="items[${rowCount}][hsn]" 
               class="item-hsn-input admin-form-control" placeholder="HSN/SAC">
      </td>
      <td style="width:70px;">
        <select name="items[${rowCount}][unit]" class="admin-form-control item-unit">
          <option>Nos</option><option>Kg</option><option>Sq.Ft</option>
          <option>Hrs</option><option>Set</option><option>Mtr</option>
          <option>Ltr</option><option>LS</option>
        </select>
      </td>
      <td style="width:80px;">
        <input type="number" name="items[${rowCount}][qty]" 
               class="item-qty admin-form-control" 
               value="${pQty}" min="0" step="0.01" placeholder="1">
      </td>
      <td style="width:110px;">
        <input type="number" name="items[${rowCount}][rate]" 
               class="item-rate admin-form-control" 
               value="${pRate}" min="0" step="0.01" placeholder="0.00">
      </td>
      <td style="width:80px;">
        <input type="number" name="items[${rowCount}][discount]" 
               class="item-discount admin-form-control" 
               value="${pDisc}" min="0" max="100" step="0.01" placeholder="0">
      </td>
      <td style="width:100px;" class="item-taxable text-end">₹0.00</td>
      <td style="width:80px;">
        <select name="items[${rowCount}][gst_rate]" class="item-gst-rate admin-form-control">
          <option value="0">0%</option>
          <option value="5">5%</option>
          <option value="12">12%</option>
          <option value="18">18%</option>
          <option value="28">28%</option>
        </select>
      </td>
      <td style="width:100px;" class="item-gst-amount text-end">₹0.00</td>
      <td style="width:110px;" class="item-total text-end fw-semibold">₹0.00</td>
      <td style="width:36px;" class="text-center">
        <button type="button" class="btn-remove-row" title="Remove row"
                style="background:none;border:none;color:#ef4444;cursor:pointer;font-size:1rem;">
          <i class="fas fa-times-circle"></i>
        </button>
      </td>`;

    tr.querySelector('.item-name-input').value = pName;
    tr.querySelector('.item-hsn-input').value  = pHsn;
    tr.querySelector('.item-unit').value       = pUnit;
    tr.querySelector('.item-gst-rate').value   = pGst;

    tbody().appendChild(tr);

    // Wire events for this row
    wireRowEvents(tr);
    renumberRows();
    recalcAll();
  };

  /* ---- WIRE ROW EVENTS ---- */
  const wireRowEvents = (tr) => {
    // Catalog autocomplete
    tr.querySelector('.item-name-input').addEventListener('change', (e) => {
      const name = e.target.value;
      const cat  = itemCatalog.find(i => i.item_name === name);
      if (cat) {
        tr.querySelector('.item-hsn-input').value = cat.hsn_sac_code || '';
        const rateInput = tr.querySelector('.item-rate');
        if (!rateInput.value) rateInput.value = parseFloat(cat.default_rate || 0).toFixed(2);
        const gstSel = tr.querySelector('.item-gst-rate');
        gstSel.value = String(parseFloat(cat.gst_rate ?? 18));
      }
      recalcAll();
    });

    // All numeric inputs trigger recalc
    tr.querySelectorAll('.item-qty, .item-rate, .item-discount, .item-gst-rate')
      .forEach(el => el.addEventListener('input', recalcAll));

    // Remove row
    tr.querySelector('.btn-remove-row').addEventListener('click', () => {
      tr.remove();
      renumberRows();
      recalcAll();
    });
  };

  /* ---- RENUMBER ROWS ---- */
  const renumberRows = () => {
    tbody().querySelectorAll('.line-item-row').forEach((tr, i) => {
      tr.querySelector('.row-num').textContent = i + 1;
    });
  };

  /* ---- CALCULATE SINGLE ROW ---- */
  const calcRow = (tr) => {
    const qty      = parseFloat(tr.querySelector('.item-qty')?.value)      || 0;
    const rate     = parseFloat(tr.querySelector('.item-rate')?.value)     || 0;
    const discount = parseFloat(tr.querySelector('.item-discount')?.value) || 0;
    const gstRate  = parseFloat(tr.querySelector('.item-gst-rate')?.value) || 0;

    const gross    = qty * rate;
    const discAmt  = gross * (discount / 100);
    const taxable  = gross - discAmt;
    const gstAmt   = taxable * (gstRate / 100);
    const total    = taxable + gstAmt;

    tr.querySelector('.item-taxable').textContent  = formatINR(taxable);
    tr.querySelector('.item-gst-amount').textContent = formatINR(gstAmt);
    tr.querySelector('.item-total').textContent    = formatINR(total);

    return { gross, discAmt, taxable, gstRate, gstAmt, total };
  };

  /* ---- RECALCULATE ALL ---- */
  const recalcAll = () => {
    const rows = tbody()?.querySelectorAll('.line-item-row') || [];
    const posCodeVal = document.getElementById('pos-state-code')?.value;
    if (posCodeVal) buyerStateCode = posCodeVal;
    const isInterstate = buyerStateCode && buyerStateCode !== sellerStateCode;

    let subtotal    = 0;
    let totalDisc   = 0;
    let taxableVal  = 0;
    let cgstTotal   = 0;
    let sgstTotal   = 0;
    let igstTotal   = 0;

    rows.forEach(tr => {
      const r = calcRow(tr);
      subtotal   += r.gross;
      totalDisc  += r.discAmt;
      taxableVal += r.taxable;

      if (isInterstate) {
        igstTotal += r.taxable * (r.gstRate / 100);
      } else {
        const half = r.taxable * (r.gstRate / 100) / 2;
        cgstTotal += half;
        sgstTotal += half;
      }
    });

    const grandRaw  = taxableVal + cgstTotal + sgstTotal + igstTotal;
    const roundOff  = Math.round(grandRaw) - grandRaw;
    const grandTotal = grandRaw + roundOff;

    // Update totals panel
    setText('tot-subtotal',   formatINR(subtotal));
    setText('tot-discount',   formatINR(totalDisc));
    setText('tot-taxable',    formatINR(taxableVal));
    setText('tot-cgst',       formatINR(cgstTotal));
    setText('tot-sgst',       formatINR(sgstTotal));
    setText('tot-igst',       formatINR(igstTotal));
    setText('tot-roundoff',   (roundOff >= 0 ? '+' : '') + formatINR(roundOff));
    setText('tot-grand',      formatINR(grandTotal));
    setText('tot-words',      NumberToWords.toWords(grandTotal));

    // Show/hide CGST+SGST vs IGST rows
    const intraRows = document.querySelectorAll('.gst-intra-row');
    const interRows = document.querySelectorAll('.gst-inter-row');
    intraRows.forEach(el => el.style.display = isInterstate ? 'none' : '');
    interRows.forEach(el => el.style.display = isInterstate ? ''     : 'none');

    // Hidden fields for form submit
    setVal('h-subtotal',    subtotal.toFixed(2));
    setVal('h-discount',    totalDisc.toFixed(2));
    setVal('h-taxable',     taxableVal.toFixed(2));
    setVal('h-cgst',        cgstTotal.toFixed(2));
    setVal('h-sgst',        sgstTotal.toFixed(2));
    setVal('h-igst',        igstTotal.toFixed(2));
    setVal('h-roundoff',    roundOff.toFixed(2));
    setVal('h-grand',       grandTotal.toFixed(2));
    setVal('h-words',       NumberToWords.toWords(grandTotal));
  };

  const setText = (id, val) => { const el = document.getElementById(id); if (el) el.textContent = val; };
  const setVal  = (id, val) => { const el = document.getElementById(id); if (el) el.value = val; };

  /* ---- PDF PREVIEW ---- */
  const previewPDF = () => {
    const previewEl = document.getElementById('pdf-preview-area');
    if (!previewEl) return;
    // Build PDF HTML
    previewEl.innerHTML = buildPDFHTML();
    const modal = new bootstrap.Modal(document.getElementById('pdfPreviewModal'));
    modal.show();
  };

  /* ---- DOWNLOAD PDF ---- */
  const downloadPDF = () => {
    const pdfContent = buildPDFHTML();
    const rawName    = document.getElementById('h-doc-number')?.value || 'document';
    const filename   = rawName.replace(/[\/\\]+/g, '-');

    // Use html2pdf.js if available
    if (window.html2pdf) {
      const wrapper = document.createElement('div');
      wrapper.style.cssText = 'position:fixed;left:0;top:0;width:710px;background:#fff;z-index:-9999;pointer-events:none;';
      wrapper.innerHTML = pdfContent;
      document.body.appendChild(wrapper);

      html2pdf().set({
        margin:      [8, 8, 8, 8],
        filename:    filename + '.pdf',
        image:       { type: 'jpeg', quality: 0.98 },
        html2canvas: { scale: 2, useCORS: true, scrollX: 0, scrollY: 0, backgroundColor: '#ffffff', windowWidth: 710 },
        jsPDF:       { unit: 'mm', format: 'a4', orientation: 'portrait' }
      }).from(wrapper.firstElementChild || wrapper).save().then(() => {
        if (wrapper.parentNode) wrapper.parentNode.removeChild(wrapper);
      }).catch(() => {
        if (wrapper.parentNode) wrapper.parentNode.removeChild(wrapper);
      });
    } else {
      // Fallback: open print dialog
      const win = window.open('', '_blank');
      win.document.write(`<html><head><title>${filename}</title></head><body>${pdfContent}</body></html>`);
      win.document.close();
      win.print();
    }
  };

  /* ---- WHATSAPP SHARE ---- */
  const shareWhatsApp = () => {
    const docNo  = document.getElementById('h-doc-number')?.value || 'Document';
    const client = document.getElementById('client-select')?.selectedOptions[0]?.text || 'Client';
    const amount = document.getElementById('tot-grand')?.textContent || '';
    const msg    = encodeURIComponent(
      `Dear ${client},\n\nPlease find your ${docNo} from Bhagirathi Enterprises.\n\nAmount: ${amount}\n\nFor any queries, contact us.\n\nRegards,\nBhagirathi Enterprises`
    );
    const phone  = document.getElementById('client-phone')?.value || '';
    window.open(`https://api.whatsapp.com/send?phone=${phone}&text=${msg}`, '_blank');
  };

  /* ---- EMAIL SHARE ---- */
  const shareEmail = () => {
    const docNo  = document.getElementById('h-doc-number')?.value || 'Document';
    const email  = document.getElementById('client-email')?.value || '';
    const amount = document.getElementById('tot-grand')?.textContent || '';
    const subject = encodeURIComponent(`${docNo} from Bhagirathi Enterprises`);
    const body    = encodeURIComponent(`Dear Sir/Madam,\n\nPlease find enclosed ${docNo}.\nAmount: ${amount}\n\nRegards,\nBhagirathi Enterprises`);
    window.location.href = `mailto:${email}?subject=${subject}&body=${body}`;
  };

  /* ---- BUILD PDF HTML ---- */
  const buildPDFHTML = () => {
    const rows = tbody()?.querySelectorAll('.line-item-row') || [];
    const docType  = document.getElementById('h-doc-type')?.value || 'Tax Invoice';
    const docNo    = document.getElementById('h-doc-number')?.value || '';
    const docDate  = document.getElementById('doc-date')?.value || '';
    const clientName = document.getElementById('client-select')?.selectedOptions[0]?.text || '';
    const grand    = document.getElementById('tot-grand')?.textContent || '';
    const words    = document.getElementById('tot-words')?.textContent || '';

    let rowsHTML = '';
    rows.forEach((tr, i) => {
      const name     = tr.querySelector('.item-name-input')?.value || '';
      const hsn      = tr.querySelector('.item-hsn-input')?.value || '';
      const unit     = tr.querySelector('.item-unit')?.value || '';
      const qty      = tr.querySelector('.item-qty')?.value || '';
      const rate     = tr.querySelector('.item-rate')?.value || '';
      const disc     = tr.querySelector('.item-discount')?.value || '0';
      const gstRate  = tr.querySelector('.item-gst-rate')?.value || '0';
      const taxable  = tr.querySelector('.item-taxable')?.textContent || '';
      const gstAmt   = tr.querySelector('.item-gst-amount')?.textContent || '';
      const total    = tr.querySelector('.item-total')?.textContent || '';

      rowsHTML += `<tr>
        <td>${i+1}</td><td>${name}<br><small style="color:#666;">${hsn}</small></td>
        <td>${unit}</td><td>${qty}</td><td>₹${parseFloat(rate||0).toFixed(2)}</td>
        <td>${disc}%</td><td>${taxable}</td><td>${gstRate}%</td>
        <td>${gstAmt}</td><td style="font-weight:600;">${total}</td>
      </tr>`;
    });

    return `
      <div style="font-family:Arial,sans-serif;max-width:800px;margin:0 auto;padding:20px;color:#1e293b;">
        <!-- Header -->
        <div style="background:linear-gradient(135deg,#0B2239,#0e2d4a);color:white;padding:24px 28px;border-radius:8px 8px 0 0;display:flex;justify-content:space-between;align-items:center;">
          <div>
            <h1 style="font-size:22px;margin:0 0 4px;font-family:Georgia,serif;">Bhagirathi Enterprises</h1>
            <p style="margin:0;font-size:11px;opacity:.7;">Rooted in Purity & Heritage. Engineered for Modern Excellence.</p>
          </div>
          <div style="text-align:right;">
            <div style="font-size:18px;font-weight:700;color:#D4AF37;">${docType}</div>
            <div style="font-size:13px;margin-top:4px;">#${docNo}</div>
            <div style="font-size:11px;opacity:.7;">Date: ${docDate}</div>
          </div>
        </div>
        <!-- Bill To -->
        <div style="background:#F8FAFC;padding:16px 28px;border:1px solid #E2E8F0;border-top:none;display:flex;gap:40px;">
          <div>
            <div style="font-size:10px;font-weight:700;letter-spacing:.1em;text-transform:uppercase;color:#0D8A72;margin-bottom:4px;">Bill To</div>
            <div style="font-weight:600;font-size:14px;">${clientName}</div>
          </div>
        </div>
        <!-- Items Table -->
        <table style="width:100%;border-collapse:collapse;margin-top:0;border:1px solid #E2E8F0;border-top:none;">
          <thead>
            <tr style="background:#0B2239;color:white;font-size:10px;text-transform:uppercase;letter-spacing:.06em;">
              <th style="padding:8px 10px;text-align:left;">#</th>
              <th style="padding:8px 10px;text-align:left;">Item / Description</th>
              <th style="padding:8px 10px;">Unit</th>
              <th style="padding:8px 10px;">Qty</th>
              <th style="padding:8px 10px;">Rate</th>
              <th style="padding:8px 10px;">Disc%</th>
              <th style="padding:8px 10px;">Taxable</th>
              <th style="padding:8px 10px;">GST%</th>
              <th style="padding:8px 10px;">GST Amt</th>
              <th style="padding:8px 10px;">Total</th>
            </tr>
          </thead>
          <tbody style="font-size:12px;">${rowsHTML}</tbody>
        </table>
        <!-- Totals -->
        <div style="display:flex;justify-content:flex-end;margin-top:0;border:1px solid #E2E8F0;border-top:none;padding:16px 28px;">
          <div style="width:260px;">
            <div style="display:flex;justify-content:space-between;padding:4px 0;font-size:12px;border-bottom:1px solid #E2E8F0;">
              <span>Subtotal</span><span>${document.getElementById('tot-subtotal')?.textContent}</span>
            </div>
            <div style="display:flex;justify-content:space-between;padding:4px 0;font-size:12px;border-bottom:1px solid #E2E8F0;">
              <span>Discount</span><span>- ${document.getElementById('tot-discount')?.textContent}</span>
            </div>
            <div style="display:flex;justify-content:space-between;padding:4px 0;font-size:12px;border-bottom:1px solid #E2E8F0;">
              <span>Taxable Value</span><span>${document.getElementById('tot-taxable')?.textContent}</span>
            </div>
            <div style="display:flex;justify-content:space-between;padding:4px 0;font-size:12px;border-bottom:2px solid #0B2239;margin-bottom:4px;">
              <span>GST</span><span>${document.getElementById('tot-cgst')?.textContent !== '₹0.00' ?
                'CGST: '+document.getElementById('tot-cgst')?.textContent+' | SGST: '+document.getElementById('tot-sgst')?.textContent :
                'IGST: '+document.getElementById('tot-igst')?.textContent}</span>
            </div>
            <div style="display:flex;justify-content:space-between;padding:6px 0;font-size:16px;font-weight:700;color:#0B2239;">
              <span>Grand Total</span><span style="color:#D4AF37;">${grand}</span>
            </div>
          </div>
        </div>
        <!-- Amount in Words -->
        <div style="background:rgba(13,138,114,.06);border:1px dashed rgba(13,138,114,.4);border-radius:4px;padding:10px 16px;margin:12px 0;font-size:12px;font-style:italic;color:#0D8A72;">
          <strong>Amount in Words:</strong> ${words}
        </div>
        <!-- Footer -->
        <div style="margin-top:20px;padding-top:16px;border-top:1px solid #E2E8F0;display:flex;justify-content:space-between;font-size:11px;color:#64748b;">
          <div>
            <strong style="color:#0B2239;">Bhagirathi Enterprises</strong><br>
            Dehradun, Uttarakhand | GSTIN: 05XXXXX | PAN: XXXXX
          </div>
          <div style="text-align:right;">
            <div style="margin-bottom:30px;font-size:11px;color:#64748b;">Authorized Signatory</div>
            <div style="border-top:1px solid #0B2239;padding-top:4px;font-weight:600;color:#0B2239;">Bhagirathi Enterprises</div>
          </div>
        </div>
        <div style="text-align:center;margin-top:12px;font-size:10px;color:#94a3b8;">
          This is a computer-generated document. No physical signature required.
        </div>
      </div>`;
  };

  return { init, addRow, recalcAll };
})();

/* ---- Auto-init if on billing page ---- */
document.addEventListener('DOMContentLoaded', () => {
  if (document.getElementById('line-items-body')) {
    GSTBilling.init();
  }
});

