/* SHREEJI INSTRUMENTS - General Certificate Functions */

// ── Unified letterhead applicator ────────────────────────────
// Uses getImg() from app.js — Promise-based canvas loader, cached after first call.
// Works reliably for all 26 certificates on all browsers.
// Applies header/footer/stamp/sign to every page of the document.
async function applyLetterhead(doc) {
  const BASE = '../assets/images';
  const [header, footer, stamp, sign] = await Promise.all([
    getImg(BASE + '/header.jpeg'),
    getImg(BASE + '/footer.jpeg'),
    getImg(BASE + '/stamp.jpeg'),
    getImg(BASE + '/sign.jpeg'),
  ]);
  const pageCount = doc.internal.getNumberOfPages();
  for (let i = 1; i <= pageCount; i++) {
    doc.setPage(i);
    if (header) doc.addImage(header, 'JPEG', 3,   3,   204, 30, undefined, 'FAST');
    if (footer) doc.addImage(footer, 'JPEG', 0,   267, 210, 30, undefined, 'FAST');
    if (stamp)  doc.addImage(stamp,  'JPEG', 113, 228, 28,  28, undefined, 'FAST');
    if (sign)   doc.addImage(sign,   'JPEG', 162, 241, 34.5, 8, undefined, 'FAST');
  }
}

window.toggleCertNoAsSerial = function(checkboxElem) {
  const useCertCheck = (checkboxElem && checkboxElem.nodeType) ? checkboxElem : (document.getElementById("useCertNoAsSerial") || (checkboxElem && typeof checkboxElem === 'object' && checkboxElem.target ? checkboxElem.target : null));
  if (!useCertCheck) return;
  
  const container = useCertCheck.closest('form') || useCertCheck.closest('.container') || useCertCheck.closest('.card') || document;
  const certNumInput = container.querySelector("#certificateNumber") || document.getElementById("certificateNumber");
  const serialNoInput = container.querySelector("#serialNo") || document.getElementById("serialNo");
  
  if (!serialNoInput) return;
  
  if (useCertCheck.checked) {
    if (certNumInput) {
      serialNoInput.value = certNumInput.value;
    }
    serialNoInput.readOnly = true;
    serialNoInput.style.backgroundColor = "#e2e8f0";
  } else {
    serialNoInput.readOnly = false;
    serialNoInput.style.backgroundColor = "";
  }
};

function initCertNoAsSerial() {
  const checkboxes = document.querySelectorAll("#useCertNoAsSerial, [name='useCertNoAsSerial']");
  checkboxes.forEach(cb => window.toggleCertNoAsSerial(cb));
}

if (document.readyState === "loading") {
  document.addEventListener("DOMContentLoaded", initCertNoAsSerial);
} else {
  initCertNoAsSerial();
}
window.addEventListener("load", initCertNoAsSerial);

document.addEventListener("change", function(e) {
  if (e.target && (e.target.id === "useCertNoAsSerial" || e.target.name === "useCertNoAsSerial")) {
    window.toggleCertNoAsSerial(e.target);
  }
});

document.addEventListener("input", function(e) {
  if (e.target && e.target.id === "certificateNumber") {
    const container = e.target.closest('form') || e.target.closest('.container') || e.target.closest('.card') || document;
    const useCertCheck = container.querySelector("#useCertNoAsSerial") || document.getElementById("useCertNoAsSerial");
    if (useCertCheck && useCertCheck.checked) {
      window.toggleCertNoAsSerial(useCertCheck);
    }
  }
});

function safeGetFormDetails() {
  const useCertCheck = document.getElementById("useCertNoAsSerial");
  if (useCertCheck && useCertCheck.checked && typeof window.toggleCertNoAsSerial === 'function') {
    window.toggleCertNoAsSerial(useCertCheck);
  }
  if (typeof window.getFormDetails === 'function') {
    try {
      const res = window.getFormDetails();
      if (res && typeof res === 'object') return res;
    } catch (e) {
      if (window.SHREEJI_DEBUG) console.warn('window.getFormDetails error:', e);
    }
  }
  if (typeof getFormDetails === 'function') {
    try {
      const res = getFormDetails();
      if (res && typeof res === 'object') return res;
    } catch (e) {
      if (window.SHREEJI_DEBUG) console.warn('getFormDetails error:', e);
    }
  }
  if (window.parent && typeof window.parent.getFormDetails === 'function') {
    try {
      const res = window.parent.getFormDetails();
      if (res && typeof res === 'object') return res;
    } catch (e) {
      if (window.SHREEJI_DEBUG) console.warn('parent.getFormDetails error:', e);
    }
  }

  // Universal Fallback: Read directly from standard DOM form elements
  const getVal = (id) => {
    const el = document.getElementById(id);
    return el ? el.value : "";
  };
  const formatDate = (val) => {
    if (!val) return "";
    if (val.includes("-")) return val.split("-").reverse().join("/");
    return val;
  };

  const certNo = getVal("certificateNumber") || getVal("cert_number");
  const partyName = getVal("partyName") || getVal("partyname");
  const calDate = formatDate(getVal("calibrationDate"));
  const nextDate = formatDate(getVal("nextCalibrationDate"));
  const siteLoc = getVal("siteLocation");
  const qty = getVal("quantity");
  const size = getVal("size");

  return {
    certificateNumber: certNo,
    calibrationDate: calDate,
    nextCalibrationDate: nextDate,
    partyName: partyName,
    siteLocation: siteLoc,
    quantity: qty,
    size: size,
    make: getVal("make"),
    modelNo: getVal("modelNo") || getVal("model_no"),
    serialNo: getVal("serialNo") || getVal("serial_no"),
    capacity: getVal("capacity"),
    selectedSubSizes: getVal("selectedSubSizes"),
    saveentry: `${window.INSTRUMENT_SLUG || 'Cert'}_${partyName}_${certNo}`
  };
}

function hasNumberedCertificatePages() {
  return ['cube_mould', 'isi_cube', 'cbr_mould', 'sieves', 'core_cutter', 'slumcone'].includes(window.INSTRUMENT_SLUG);
}

function incrementPrintedCertificateNumber(baseCertNo, increment) {
  if (increment === 0) return baseCertNo;
  const match = baseCertNo.match(/^(.+-[0-9]{4})([0-9]{2,})$/);
  if (!match) return baseCertNo;
  return match[1] + String(Number(match[2]) + increment).padStart(match[2].length, '0');
}

function safeAddCertificateDetails(doc, details) {
  if (hasNumberedCertificatePages()) {
    window.addCertificateDetails(doc, details);
    return;
  }
  let executed = false;
  if (typeof window.addCertificateDetails === 'function') {
    try {
      window.addCertificateDetails(doc, details);
      executed = true;
    } catch (e) {
      console.error("Error executing window.addCertificateDetails:", e);
      executed = true; // Mark executed so fallback drawer does not double-draw over custom details
    }
  }
  if (!executed && typeof addCertificateDetails === 'function') {
    try {
      addCertificateDetails(doc, details);
      executed = true;
    } catch (e) {
      console.error("Error executing addCertificateDetails:", e);
      executed = true;
    }
  }
  if (!executed && window.parent && typeof window.parent.addCertificateDetails === 'function') {
    try {
      window.parent.addCertificateDetails(doc, details);
      executed = true;
    } catch (e) {
      console.error("Error executing window.parent.addCertificateDetails:", e);
      executed = true;
    }
  }
  if (!executed) {
    console.warn("No custom addCertificateDetails executed. Running universal fallback drawer.");
    drawFallbackCertificateContent(doc, details);
  }
}

function drawFallbackCertificateContent(doc, details) {
  details = details || safeGetFormDetails();
  let qty = parseInt(details.quantity);
  if (isNaN(qty) || qty <= 0) qty = 1;

  let sizeStr = details.size || "";
  let [length, height, width] = sizeStr.includes("x") ? sizeStr.split("x").map(s => s.trim()) : [sizeStr, "", ""];
  const headers = [["SR.NO", "LENGTH", "HEIGHT", "WIDTH"]];
  const allRows = [];
  for (let i = 1; i <= qty; i++) {
    allRows.push([i, length || "", height || "", width || ""]);
  }

  const rawSlug = window.INSTRUMENT_SLUG || "CUBE_MOULD";
  const titleText = "TEST REPORT FOR " + rawSlug.replace(/_/g, ' ').toUpperCase();
  const pageCount = Math.ceil(allRows.length / 10);

  function incrementCertNo(baseCertNo, inc) {
    if (inc === 0) return baseCertNo;
    let val = baseCertNo;
    for (let i = 0; i < inc; i++) {
      const match = val.match(/^(.*?)(\d+)$/);
      if (match) {
        const prefix = match[1];
        const numStr = match[2];
        const nextNum = parseInt(numStr, 10) + 1;
        const paddedNum = String(nextNum).padStart(numStr.length, '0');
        val = prefix + paddedNum;
      } else break;
    }
    return val;
  }

  for (let page = 0; page < pageCount; page++) {
    if (page > 0) doc.addPage();
    let Yalign = 50;
    let pageRows = allRows.slice(page * 10, page * 10 + 10);
    let pageRefNo = incrementCertNo(details.certificateNumber || "", page);

    doc.setFont("helvetica", "bold");
    doc.setFontSize(22);
    doc.text(titleText, doc.internal.pageSize.getWidth() / 2, Yalign, { align: 'center' });
    
    if (details.size) {
      Yalign += 7;
      doc.text(`${details.size}`, doc.internal.pageSize.getWidth() / 2, Yalign, { align: 'center' });
    }

    doc.setFontSize(12);
    Yalign += 10;
    doc.text(`DATE:-${details.calibrationDate || ''}`, 155, Yalign);
    doc.text(`REF NO                        :-     ${pageRefNo}`, 14, Yalign);
    Yalign += 10;
    doc.text(`NAME OF PARTY        :-     ${details.partyName || ''}`, 14, Yalign);
    Yalign += 10;
    doc.text(`EQUIPMENT NAME     :-     ${rawSlug.replace(/_/g, ' ').toUpperCase()} (${details.size || ''})`, 14, Yalign);
    Yalign += 10;
    doc.text(`NEXT DUE DATE        :-     ${details.nextCalibrationDate || ''}`, 14, Yalign);

    const siteLocPrefix = "SITE LOCATION          :-     ";
    const prefixWidth = doc.getTextWidth(siteLocPrefix);
    const maxWidth = 180 - prefixWidth;
    const siteLocStr = details.siteLocation || "";
    const siteLocLines = doc.splitTextToSize(siteLocStr, maxWidth);
    Yalign += 10;
    doc.text(siteLocPrefix + (siteLocLines[0] || ""), 14, Yalign);
    for (let i = 1; i < siteLocLines.length; i++) {
      Yalign += 4;
      doc.text(siteLocLines[i], 14 + prefixWidth, Yalign);
    }
    Yalign += ((siteLocLines.length - 1) + 5);

    if (typeof doc.autoTable === 'function') {
      try {
        doc.autoTable({
          head: headers,
          body: pageRows,
          startY: Yalign + 2,
          styles: { fontSize: 12, lineColor: [0, 0, 0], textColor: [0, 0, 0], lineWidth: 0.2, halign: 'center' },
          headStyles: { fontSize: 15, fillColor: [255, 255, 255], textColor: [0, 0, 0], lineColor: [0, 0, 0], lineWidth: 0.2 }
        });
        Yalign = (doc.autoTable.previous && typeof doc.autoTable.previous.finalY === 'number') ? doc.autoTable.previous.finalY : Yalign + 40;
      } catch (e) {
        Yalign += 40;
      }
    } else {
      let curY = Yalign + 5;
      doc.setFontSize(14);
      doc.rect(14, curY, 180, 8);
      doc.text("SR.NO", 20, curY + 6);
      doc.text("LENGTH", 60, curY + 6);
      doc.text("HEIGHT", 110, curY + 6);
      doc.text("WIDTH", 160, curY + 6);
      curY += 8;
      doc.setFontSize(12);
      for (let r of pageRows) {
        doc.rect(14, curY, 180, 8);
        doc.text(String(r[0]), 20, curY + 6);
        doc.text(String(r[1]), 60, curY + 6);
        doc.text(String(r[2]), 110, curY + 6);
        doc.text(String(r[3]), 160, curY + 6);
        curY += 8;
      }
      Yalign = curY;
    }

    let endY = Math.max(Yalign + 6, 198);
    doc.setFont("helvetica", "bold");
    doc.setFontSize(10);
    doc.text("CALIBRATED BY: YOGESH B JOSHI", 14, endY);
    doc.setFontSize(9);
    const rem1 = doc.splitTextToSize("• REMARKS: This certificate is valid for 12 months from the date of calibration.", 85);
    let rY = endY + 6;
    for (let line of rem1) { doc.text(line, 14, rY); rY += 4.5; }
    const rem2 = doc.splitTextToSize("• This certificate refers to the value obtained at the time of calibration.", 85);
    for (let line of rem2) { doc.text(line, 14, rY); rY += 4.5; }
    doc.setFont("helvetica", "bold");
    doc.setFontSize(10.5);
    doc.text("FOR, " + (window.PDF_COMPANY_NAME || "SHREEJI INSTRUMENTS"), 150, 236);
    doc.text("PROPRIETOR", 170, 254);
  }
}

const CERTIFICATE_CONFIG = {
  apiBase: typeof SHREEJI_CONFIG !== 'undefined' ? SHREEJI_CONFIG.apiBase : '/api',
  certificatePath: typeof SHREEJI_CONFIG !== 'undefined' ? SHREEJI_CONFIG.appUrl + '/certificates' : '/certificates',
};

let formModified = false;
let pdfSaved = false;
window.isPdfSaved = function() {
  return pdfSaved;
};

// Enable/disable the buttons that require a saved certificate.
// Called on page load, after every form edit, and after every successful save.
function updateDockState() {
  document.querySelectorAll('#sideDock [data-requires-save]').forEach(btn => {
    btn.disabled = !pdfSaved;
    btn.title    = pdfSaved ? '' : 'Save the certificate first';
  });
  if (window.parent && typeof window.parent.notifyIframeChange === 'function') {
    window.parent.notifyIframeChange();
  }
}

// â”€â”€ Dock Toggle â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€
function toggleDock() {
  const dock = document.getElementById('sideDock');
  if (dock) {
    dock.classList.toggle('active');
  }
}

// â”€â”€ Close dock when clicking elsewhere â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€
document.addEventListener('click', function(e) {
  const dock = document.getElementById('sideDock');
  const toggle = document.querySelector('.dock-toggle');
  if (dock && toggle && !dock.contains(e.target) && !toggle.contains(e.target)) {
    dock.classList.remove('active');
  }
});

// â”€â”€ Form modification tracking â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€
const form = document.getElementById('calibrationForm');
if (form) {
  form.addEventListener('input', function() {
    formModified = true;
    pdfSaved = false;
    updateDockState();
    const reminder = document.getElementById('unsavedReminder');
    if (reminder) reminder.classList.add('show');
  });
}

// â”€â”€ Back button with save prompt â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€
function goBackOrPromptSave() {
  const goBack = () => {
    if (document.referrer && document.referrer.indexOf(window.location.hostname) !== -1) {
      window.history.back();
    } else {
      window.location.href = '../index.php';
    }
  };

  if (formModified) {
    if (confirm('You have unsaved changes. Are you sure you want to go back?')) {
      goBack();
    }
  } else {
    goBack();
  }
}

// â”€â”€ Calculate next calibration date (1 year from now) â”€â”€â”€â”€
function calculateNextDate() {
  const calibDate = document.getElementById('calibrationDate');
  const nextDate = document.getElementById('nextCalibrationDate');
  if (calibDate && nextDate && calibDate.value) {
    let dateStr = calibDate.value;
    if (dateStr.includes('/')) {
      const parts = dateStr.split('/');
      if (parts.length === 3) {
        dateStr = `${parts[2]}-${parts[1]}-${parts[0]}`;
      }
    }
    const date = new Date(dateStr);
    if (!isNaN(date.getTime())) {
      date.setFullYear(date.getFullYear() + 1);
      // Subtract 1 day for exact 1 year validity
      date.setDate(date.getDate() - 1);
      const year = date.getFullYear();
      const month = String(date.getMonth() + 1).padStart(2, '0');
      const day = String(date.getDate()).padStart(2, '0');
      nextDate.value = `${year}-${month}-${day}`;
    }
  }
}

// ── Default Make Mapping & Global Uppercase Input Enforcement ──
const DEFAULT_MAKE_BY_SLUG = {
  weight_balance: 'REPTECH',
  ph_meter: 'HANNA',
  tds_meter: 'HANNA',
  digital_thermo: 'GLOBAL',
  hydrometer: 'GLOBAL',
  vernier_caliper: 'ACCU PLUS',
};

function resolveInstrumentSlugForDefaults() {
  let slug = window.INSTRUMENT_SLUG || '';
  if (!slug) {
    try {
      const pathParts = window.location.pathname.split('/');
      const filename = pathParts[pathParts.length - 1] || '';
      slug = filename.replace('.php', '');
      if (slug === 'cloud_cube') slug = 'cube_mould';
    } catch (e) {}
  }
  return slug;
}

function getDefaultMakeForSlug(slug) {
  return DEFAULT_MAKE_BY_SLUG[slug] || 'SHREEJI';
}

function isUppercaseTargetElement(el) {
  if (!el || el.disabled) return false;
  if (!el.closest || !el.closest('#calibrationForm')) return false;
  if (el.classList && el.classList.contains('no-uppercase')) return false;
  const tag = (el.tagName || '').toUpperCase();
  if (tag === 'TEXTAREA') return true;
  if (tag !== 'INPUT') return false;
  const type = String(el.type || 'text').toLowerCase();
  return type === 'text' || type === 'search' || type === 'tel' || type === 'url';
}

function enforceElementUppercase(el) {
  if (!isUppercaseTargetElement(el) || typeof el.value !== 'string') return;
  const upper = el.value.toUpperCase();
  if (el.value !== upper) {
    const isFocused = document.activeElement === el;
    const start = el.selectionStart;
    const end = el.selectionEnd;
    el.value = upper;
    if (isFocused && typeof start === 'number' && typeof end === 'number') {
      try { el.setSelectionRange(start, end); } catch (e) {}
    }
  }
}

(function installUppercaseStyleAndHandlers() {
  if (typeof document === 'undefined') return;
  if (!document.getElementById('shreeji-uppercase-style')) {
    const style = document.createElement('style');
    style.id = 'shreeji-uppercase-style';
    style.textContent = `
      #calibrationForm input[type="text"],
      #calibrationForm input:not([type]),
      #calibrationForm input[type="search"],
      #calibrationForm input[type="tel"],
      #calibrationForm input[type="url"],
      #calibrationForm textarea {
        text-transform: uppercase;
      }
    `;
    (document.head || document.documentElement).appendChild(style);
  }
  document.addEventListener('input', (e) => enforceElementUppercase(e.target), true);
  document.addEventListener('change', (e) => enforceElementUppercase(e.target), true);
})();

document.addEventListener('DOMContentLoaded', () => {
  const calibDateInput = document.getElementById('calibrationDate');
  const urlParams = new URLSearchParams(window.location.search);
  const isNew = !urlParams.get('id');

  // Ensure Make field is editable and prefilled with its instrument default on new forms
  const makeInput = document.getElementById('make');
  if (makeInput) {
    makeInput.readOnly = false;
    makeInput.removeAttribute('readonly');
    if (isNew && (!makeInput.value || !makeInput.value.trim())) {
      makeInput.value = getDefaultMakeForSlug(resolveInstrumentSlugForDefaults());
    }
  }

  // Normalize any initial form text values to uppercase
  document.querySelectorAll('#calibrationForm input, #calibrationForm textarea').forEach(enforceElementUppercase);

  if (calibDateInput && (!calibDateInput.value || isNew)) {
    const today = new Date();
    const year = today.getFullYear();
    const month = String(today.getMonth() + 1).padStart(2, '0');
    const day = String(today.getDate()).padStart(2, '0');
    calibDateInput.value = `${year}-${month}-${day}`;
    calculateNextDate();
  }
});

// â”€â”€ Show/Hide Loader â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€
function showLoader(message = 'Processing...') {
  const overlay = document.getElementById('customLoaderOverlay');
  const text = document.getElementById('loaderText');
  const spinner = document.getElementById('loaderSpinner');
  const tick = document.getElementById('loaderTick');
  
  if (overlay) {
    overlay.classList.add('active');
    if (text) text.textContent = message;
    if (spinner) spinner.style.display = 'block';
    if (tick) tick.style.display = 'none';
  }
}

function showLoaderProgress(message = 'Processing...', percentage = 0) {
  const overlay = document.getElementById('customLoaderOverlay') || document.getElementById('loaderOverlay');
  const text = document.getElementById('loaderText');
  const spinner = document.getElementById('loaderSpinner');
  const tick = document.getElementById('loaderTick');
  
  if (overlay) {
    overlay.classList.add('active');
    const safePct = Math.min(100, Math.max(0, Math.round(percentage)));
    if (text) text.textContent = `${message} (${safePct}%)`;
    if (spinner) spinner.style.display = 'block';
    if (tick) tick.style.display = 'none';

    let progressTrack = spinner.querySelector('.loader-progress-track');
    if (!progressTrack) {
      progressTrack = document.createElement('div');
      progressTrack.className = 'loader-progress-track';
      progressTrack.style.cssText = 'width: 240px; height: 12px; background: #e2e8f0; border-radius: 6px; margin: 12px auto; overflow: hidden; position: relative; border: 1px solid #cbd5e1;';
      const fill = document.createElement('div');
      fill.className = 'loader-progress-fill';
      fill.style.cssText = 'width: 0%; height: 100%; background: linear-gradient(90deg, #1334a5, #00796b); transition: width 0.25s ease; border-radius: 6px;';
      progressTrack.appendChild(fill);
      spinner.appendChild(progressTrack);
    }
    const fill = progressTrack.querySelector('.loader-progress-fill');
    if (fill) {
      fill.style.width = `${safePct}%`;
    }
  }
}
window.showLoaderProgress = showLoaderProgress;

function hideLoader() {
  const overlay = document.getElementById('customLoaderOverlay') || document.getElementById('loaderOverlay');
  if (overlay) overlay.classList.remove('active');
}

function showLoaderSuccess(message = 'Done! âœ¨') {
  const text = document.getElementById('loaderText');
  const spinner = document.getElementById('loaderSpinner');
  const tick = document.getElementById('loaderTick');
  
  if (spinner) spinner.style.display = 'none';
  if (tick) tick.style.display = 'flex';
  if (text) text.textContent = message;
  
  setTimeout(hideLoader, 2000);
}

// â”€â”€ Setup OK button in loader â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€
document.addEventListener('DOMContentLoaded', function() {
  const okBtn = document.getElementById('loaderOkkBtn');
  if (okBtn) {
    okBtn.addEventListener('click', hideLoader);
  }
});

// â”€â”€ Preview PDF â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€
async function preview() {
  const activeForm = document.getElementById('calibrationForm') || document.querySelector('form');
  if (activeForm && !activeForm.checkValidity()) {
    activeForm.reportValidity();
    const firstInvalid = activeForm.querySelector(':invalid');
    if (firstInvalid) firstInvalid.focus();
    if (typeof Toast !== 'undefined') {
      Toast.warn('Please fill out all required fields before previewing.');
    } else {
      alert('Please fill out all required fields before previewing.');
    }
    return;
  }

  showLoader('Generating PDF preview...');
  
  try {
    const { jsPDF } = window.jspdf;
    const doc = new jsPDF({ orientation: 'p', unit: 'mm', format: 'a4' });
    
    // Add certificate details using template's addCertificateDetails function
    const details = safeGetFormDetails();
    safeAddCertificateDetails(doc, details);
    
    // Apply letterhead images (header, footer, stamp, sign)
    if (typeof applyLetterhead === 'function') {
      await applyLetterhead(doc);
    }
    
    if (typeof addQRCodeToPDF === 'function') {
      addQRCodeToPDF(doc, details.certificateNumber);
    }

    // Display in popup modal if available, creating the blob URL in the modal's window so it can be displayed and revoked cleanly
    const targetWin = (window.parent && typeof window.parent.showGlobalPreviewModal === 'function')
      ? window.parent
      : (typeof window.showGlobalPreviewModal === 'function' ? window : null);

    if (targetWin) {
      const pdfBytes = new targetWin.Uint8Array(doc.output('arraybuffer'));
      const pdfBlob = new targetWin.Blob([pdfBytes], { type: 'application/pdf' });
      const pdfUrl = targetWin.URL.createObjectURL(pdfBlob);
      targetWin.showGlobalPreviewModal(pdfUrl);
    } else {
      const pdfUrl = doc.output('bloburi');
      window.open(pdfUrl, '_blank');
    }
    
    hideLoader();
    if (typeof Toast !== 'undefined') {
      Toast.success('PDF preview ready!');
    }
  } catch (error) {
    console.error('Error generating preview:', error);
    hideLoader();
    if (typeof Toast !== 'undefined') {
      Toast.error('Error generating preview: ' + error.message);
    } else {
      alert('Error generating preview: ' + error.message);
    }
  }
}

// ── Print Certificate ──────────────────────────────────
async function printBlankCertificate() {
  const activeForm = document.getElementById('calibrationForm') || document.querySelector('form');
  if (activeForm && !activeForm.checkValidity()) {
    activeForm.reportValidity();
    const firstInvalid = activeForm.querySelector(':invalid');
    if (firstInvalid) firstInvalid.focus();
    if (typeof Toast !== 'undefined') Toast.warn('Please fill all required fields before printing.');
    else alert('Please fill all required fields before printing.');
    return;
  }

  showLoader('Preparing print...');
  
  try {
    const { jsPDF } = window.jspdf;
    const doc = new jsPDF({ orientation: 'p', unit: 'mm', format: 'a4' });
    
    const details = safeGetFormDetails();
    safeAddCertificateDetails(doc, details);
    
    // Images (header, footer, stamp, sign) are excluded during printing as requested
    
    if (typeof addQRCodeToPDF === 'function') {
      addQRCodeToPDF(doc, details.certificateNumber);
    }

    const pdfUrl = doc.output('bloburi');
    const printWindow = window.open(pdfUrl);
    
    setTimeout(() => {
      if (printWindow) printWindow.print();
    }, 500);
    
    showLoaderSuccess('Print dialog opened!');
    if (typeof Toast !== 'undefined') Toast.success('Print dialog opened!');
  } catch (error) {
    console.error('Error printing:', error);
    hideLoader();
    if (typeof Toast !== 'undefined') Toast.error('Error printing: ' + error.message);
    else alert('Error printing: ' + error.message);
  }
}

// ── Share PDF ──────────────────────────────────────────
async function sharePDF() {
  const activeForm = document.getElementById('calibrationForm') || document.querySelector('form');
  if (activeForm && !activeForm.checkValidity()) {
    activeForm.reportValidity();
    const firstInvalid = activeForm.querySelector(':invalid');
    if (firstInvalid) firstInvalid.focus();
    if (typeof Toast !== 'undefined') Toast.warn('Please fill all required fields before sharing.');
    else alert('Please fill all required fields before sharing.');
    return;
  }

  showLoader('Generating shareable PDF...');
  
  try {
    const { jsPDF } = window.jspdf;
    const doc = new jsPDF({ orientation: 'p', unit: 'mm', format: 'a4' });
    
    const details = safeGetFormDetails();
    safeAddCertificateDetails(doc, details);
    if (typeof applyLetterhead === 'function') {
      await applyLetterhead(doc);
    }
    if (typeof addQRCodeToPDF === 'function') {
      addQRCodeToPDF(doc, details.certificateNumber);
    }

    const pdfBlob = doc.output('blob');
    const pdfUrl = URL.createObjectURL(pdfBlob);
    const fileName = `${details.saveentry || 'certificate'}.pdf`;
    const pdfFile = new File([pdfBlob], fileName, { type: "application/pdf" });
    
    if (navigator.share && navigator.canShare && navigator.canShare({ files: [pdfFile] })) {
      await navigator.share({
        files: [pdfFile],
        title: 'Calibration Certificate',
        text: 'Calibration Certificate from Shreeji Instruments'
      });
      showLoaderSuccess('Shared successfully!');
      if (typeof Toast !== 'undefined') Toast.success('Shared successfully!');
    } else {
      window.open(pdfUrl);
      showLoaderSuccess('Download started!');
      if (typeof Toast !== 'undefined') Toast.info('PDF downloaded for sharing.');
    }
  } catch (error) {
    console.error('Error sharing PDF:', error);
    hideLoader();
    if (error.name !== 'AbortError') {
      if (typeof Toast !== 'undefined') Toast.error('Error sharing: ' + error.message);
      else alert('Error sharing: ' + error.message);
    }
  }
}

// ── Generate PDF with Letterhead ───────────────────────
async function generatePDF() {
  const activeForm = document.getElementById('calibrationForm') || document.querySelector('form');
  if (activeForm && !activeForm.checkValidity()) {
    activeForm.reportValidity();
    const firstInvalid = activeForm.querySelector(':invalid');
    if (firstInvalid) firstInvalid.focus();
    if (typeof Toast !== 'undefined') Toast.warn('Please fill all required fields before generating PDF.');
    else alert('Please fill all required fields before generating PDF.');
    return;
  }

  showLoader('Generating PDF...');

  try {
    const { jsPDF } = window.jspdf;
    const doc = new jsPDF({ orientation: 'p', unit: 'mm', format: 'a4' });

    const details = safeGetFormDetails();
    safeAddCertificateDetails(doc, details);
    if (typeof applyLetterhead === 'function') {
      await applyLetterhead(doc);
    }
    if (typeof addQRCodeToPDF === 'function') {
      addQRCodeToPDF(doc, details.certificateNumber);
    }

    const pdfBlob = doc.output('blob');
    const fileName = `${details.saveentry || 'certificate'}.pdf`;
    await savePDFWithLocation(pdfBlob, fileName);
    
    showLoaderSuccess('PDF Downloaded!');
    if (typeof Toast !== 'undefined') Toast.success('PDF downloaded successfully!');
  } catch (error) {
    console.error('Error generating PDF:', error);
    hideLoader();
    if (typeof Toast !== 'undefined') Toast.error('Error generating PDF: ' + error.message);
    else alert('Error generating PDF: ' + error.message);
  }
}

// ── Generate PDF without Letterhead ───────────────────
async function generatePDFblankpg() {
  const activeForm = document.getElementById('calibrationForm') || document.querySelector('form');
  if (activeForm && !activeForm.checkValidity()) {
    activeForm.reportValidity();
    const firstInvalid = activeForm.querySelector(':invalid');
    if (firstInvalid) firstInvalid.focus();
    if (typeof Toast !== 'undefined') Toast.warn('Please fill all required fields before generating PDF.');
    else alert('Please fill all required fields before generating PDF.');
    return;
  }

  showLoader('Generating PDF (Blank Page)...');

  try {
    const { jsPDF } = window.jspdf;
    const doc = new jsPDF({ orientation: 'p', unit: 'mm', format: 'a4' });

    const details = safeGetFormDetails();
    safeAddCertificateDetails(doc, details);
    if (typeof addQRCodeToPDF === 'function') {
      addQRCodeToPDF(doc, details.certificateNumber);
    }

    const pdfBlob = doc.output('blob');
    const fileName = `${details.saveentry || 'certificate'}.pdf`;
    await savePDFWithLocation(pdfBlob, fileName);
    
    showLoaderSuccess('PDF Downloaded!');
    if (typeof Toast !== 'undefined') Toast.success('PDF downloaded (blank format)!');
  } catch (error) {
    console.error('Error generating PDF:', error);
    hideLoader();
    if (typeof Toast !== 'undefined') Toast.error('Error generating PDF: ' + error.message);
    else alert('Error generating PDF: ' + error.message);
  }
}


// â”€â”€ Save PDF with Location â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€
async function savePDFWithLocation(pdfBlob, fileName = 'certificate.pdf') {
  const url = URL.createObjectURL(pdfBlob);
  const link = document.createElement('a');
  link.href = url;
  link.download = fileName;
  document.body.appendChild(link);
  link.click();
  document.body.removeChild(link);
  URL.revokeObjectURL(url);
}

// â”€â”€ Prefill Flow â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€
function collectCertFormData() {
  const formDataObj = {};
  if (!form) return formDataObj;
  const inputs = form.querySelectorAll('input, select, textarea');
  inputs.forEach(input => {
    if (input.type === 'file' || input.type === 'submit' || input.type === 'button') return;
    const key = input.id || input.name;
    if (!key) return;
    if (input.type === 'checkbox' || input.type === 'radio') {
      formDataObj[key] = input.checked ? (input.value || true) : false;
    } else {
      formDataObj[key] = input.value;
    }
  });
  return formDataObj;
}

function getCertFormFingerprint() {
  return JSON.stringify(collectCertFormData());
}

window._savedFormFingerprint = null;
window._hasExistingPdfUrl = false;

function formatCertTimestamp(ts) {
  if (!ts) return '—';
  const normalized = String(ts).replace(' ', 'T');
  const d = new Date(normalized);
  if (isNaN(d.getTime())) return String(ts);
  return d.toLocaleString('en-IN', {
    day: '2-digit',
    month: 'short',
    year: 'numeric',
    hour: '2-digit',
    minute: '2-digit',
    hour12: true
  });
}

function updateCertificateTimestampsUI(createdAt, updatedAt) {
  const box = document.getElementById('certTimestampMeta');
  const createdEl = document.getElementById('certCreatedAtText');
  const updatedEl = document.getElementById('certUpdatedAtText');
  if (!box || !createdEl || !updatedEl) return;
  if (!createdAt && !updatedAt) return;
  createdEl.textContent = formatCertTimestamp(createdAt);
  updatedEl.textContent = formatCertTimestamp(updatedAt || createdAt);
  box.style.display = 'flex';
}

async function prefillForm() {
  const urlParams = new URLSearchParams(window.location.search);
  const certId = urlParams.get('id');
  if (certId) {
    window.CURRENT_CERT_ID = parseInt(certId, 10);
  }
  
  // Make the certificate number field read-only
  const certNumInput = document.getElementById('certificateNumber');
  if (certNumInput) {
    certNumInput.readOnly = true;
    certNumInput.style.backgroundColor = '#f1f5f9';
    certNumInput.style.cursor = 'not-allowed';
  }
  
  if (!certId) {
    // New certificate: Fetch next monthly sequence certificate number
    let slug = window.INSTRUMENT_SLUG;
    if (!slug) {
      try {
        const pathParts = window.location.pathname.split('/');
        const filename = pathParts[pathParts.length - 1];
        slug = filename.replace('.php', '');
        if (slug === 'cloud_cube') slug = 'cube_mould';
      } catch (e) {}
    }
    if (!slug) slug = 'autolevel';
    
    try {
      const response = await fetch(CERTIFICATE_CONFIG.apiBase + '/get_next_certificate_number.php?instrument_type=' + slug);
      const result = await response.json();
      if (result.success && result.next_certificate_number && certNumInput) {
        let finalCertNo = result.next_certificate_number;
        if (window.parent && typeof window.parent.getUniqueCertificateNumber === 'function') {
          let parentSlug = window.INSTRUMENT_SLUG;
          if (!parentSlug) {
            try {
              const pathParts = window.location.pathname.split('/');
              const filename = pathParts[pathParts.length - 1];
              parentSlug = filename.replace('.php', '');
              if (parentSlug === 'cloud_cube') parentSlug = 'cube_mould';
            } catch (e) {}
          }
          if (!parentSlug) parentSlug = 'autolevel';
          finalCertNo = window.parent.getUniqueCertificateNumber(parentSlug, finalCertNo, window);
        }
        certNumInput.value = finalCertNo;
        certNumInput.readOnly = true;
        certNumInput.dispatchEvent(new Event('input', { bubbles: true }));
      }
    } catch (error) {
      if (window.SHREEJI_DEBUG) console.error('Error fetching next certificate number:', error);
    }
    return;
  }

  try {
    showLoader('Loading certificate details...');
    const response = await fetch(CERTIFICATE_CONFIG.apiBase + '/get_certificate.php?id=' + certId);
    const result = await response.json();
    hideLoader();

    if (result.success && result.form_data) {
      const formData = result.form_data;
      window.hasSavedPdfPageCount = Number.isInteger(formData.pdfPageCount) && formData.pdfPageCount > 0;
      if (hasNumberedCertificatePages()) {
        window.hasSavedNumberedCertificatePages = Array.isArray(formData.certificatePageNumbers) || Array.isArray(formData.cubeMouldPageNumbers)
          || (window.INSTRUMENT_SLUG === 'isi_cube' && formData.isiCubePdfVersion === 2);
      }

      // Sync "Use Certificate No. as Serial No." state before setting inputs so
      // custom serial numbers from existing or legacy certificates are never overwritten.
      const prefillCertCheck = document.getElementById('useCertNoAsSerial');
      if (prefillCertCheck) {
        if (Object.prototype.hasOwnProperty.call(formData, 'useCertNoAsSerial')) {
          prefillCertCheck.checked = Boolean(formData.useCertNoAsSerial);
        } else if (formData.serialNo && formData.certificateNumber && formData.serialNo !== formData.certificateNumber) {
          prefillCertCheck.checked = false;
        }
        if (typeof window.toggleCertNoAsSerial === 'function') {
          window.toggleCertNoAsSerial(prefillCertCheck);
        }
      }

      // Loop through all saved keys and set form values
      for (const [key, value] of Object.entries(formData)) {
        let input = document.getElementById(key);
        if (!input && key.toLowerCase() === 'partyname') {
          input = document.getElementById('partyName') || document.getElementById('partyname');
        }
        if (input) {
          if (input.type === 'checkbox') {
            input.checked = Boolean(value);
          } else {
            input.value = value;
          }
          // Dispatch input/change event so local listeners update
          input.dispatchEvent(new Event('input', { bubbles: true }));
          input.dispatchEvent(new Event('change', { bubbles: true }));
        }
      }
      
      // Custom triggers for dynamic pages
      // 1. CTM Machine: show reading boxes based on Proving Ring value
      if (typeof showInputBoxes === 'function') {
        showInputBoxes();
      }
      
      // 2. Test Sieves: restore selected sub-sizes checkboxes and rows
      if (typeof updateSubSizes === 'function') {
        updateSubSizes();
      }
      if (typeof restoreSievesState === 'function') {
        restoreSievesState();
        setTimeout(restoreSievesState, 50);
        setTimeout(restoreSievesState, 300);
      }

      // 3. Cube Mould / ISI Cube: generate and restore serial input fields
      if (typeof generateSerialInputs === 'function') {
        generateSerialInputs();
        for (const [key, value] of Object.entries(formData)) {
          if (key.startsWith('serial')) {
            let sInput = document.getElementById(key);
            if (sInput) sInput.value = value;
          }
        }
      }

      // 4. Custom dynamic rows/fields hook (e.g., CBR Mould rows, custom Proctor size)
      if (typeof window.restoreDynamicFormFields === 'function') {
        window.restoreDynamicFormFields(formData);
      }

      // 5. Sync Random/Custom Readings toggle visibility after values are restored
      if (typeof window.syncReadingsToggleState === 'function') {
        window.syncReadingsToggleState(true, formData);
      }
      
      // 3. Sticker rendering trigger
      if (typeof generateInfoSticker === 'function') {
        setTimeout(generateInfoSticker, 500);
      }
      
      // Mark as saved so they don't get prompt unless they edit
      pdfSaved = true;
      formModified = false;
      updateDockState();
      const reminder = document.getElementById('unsavedReminder');
      if (reminder) reminder.classList.remove('show');

      // Update title to show editing mode
      const titleEl = document.querySelector('.container h2.centered');
      if (titleEl) {
        titleEl.textContent += ' (Editing)';
      }

      if (result.certificate) {
        window._hasExistingPdfUrl = Boolean(result.certificate.pdf_url);
        updateCertificateTimestampsUI(result.certificate.created_at, result.certificate.updated_at);
        if (result.certificate.party_id && typeof window.setSelectedCompanyForInlineEdit === 'function') {
          window.setSelectedCompanyForInlineEdit(result.certificate.party_id, result.certificate.party_name);
        }
      }
      window._savedFormFingerprint = getCertFormFingerprint();
      setTimeout(() => {
        if (!formModified) {
          window._savedFormFingerprint = getCertFormFingerprint();
        }
      }, 380);
    }
  } catch (error) {
    if (window.SHREEJI_DEBUG) console.error('Prefill error:', error);
    hideLoader();
  }
}

// ───────────────────────────────── Upload Certificate to Backend ─────────────
document.addEventListener('DOMContentLoaded', function() {
  const dock = document.getElementById('sideDock');
  if (dock) {
    // Dynamically inject mobile close button if not exists
    if (!document.getElementById('dockCloseBtn')) {
      const closeBtn = document.createElement('button');
      closeBtn.className = 'dock-close-btn';
      closeBtn.type = 'button';
      closeBtn.id = 'dockCloseBtn';
      closeBtn.innerHTML = '&times;';
      closeBtn.addEventListener('click', toggleDock);
      dock.prepend(closeBtn);
    }
    // Check if Save button already exists in side dock
    let uploadBtn = document.getElementById('uploadBtn') || dock.querySelector('button[onclick*="generatePDF"]');
    
    // If no dedicated save/upload button exists, create it dynamically
    if (!document.getElementById('uploadBtn')) {
      const newUploadBtn = document.createElement('button');
      newUploadBtn.className = 'dock-button';
      newUploadBtn.type = 'button';
      newUploadBtn.id = 'uploadBtn';
      newUploadBtn.innerHTML = '📄 SAVE';
      
      // Place it right before the print button or as the second item
      const printBtn = dock.querySelector('button[onclick*="print"]');
      if (printBtn) {
        dock.insertBefore(newUploadBtn, printBtn);
      } else {
        dock.appendChild(newUploadBtn);
      }
    }
  }

  // Initial dock state: locked for new certs; prefillForm unlocks for existing certs
  updateDockState();

  const uploadBtn = document.getElementById('uploadBtn');
  if (uploadBtn) {
    uploadBtn.addEventListener('click', async function() {
      if (!form || !form.checkValidity()) {
        const errorMsg = 'Please fill all required fields in the form.';
        if (window.frameElement) {
          window.frameElement.dispatchEvent(new CustomEvent('iframeSaveError', { detail: { message: errorMsg } }));
        }
        alert(errorMsg);
        return;
      }

      const urlParamsNow = new URLSearchParams(window.location.search);
      const activeCertId = window.CURRENT_CERT_ID || urlParamsNow.get('id');
      const hasCurrentLayout = hasNumberedCertificatePages()
        ? window.hasSavedNumberedCertificatePages
        : window.hasSavedPdfPageCount;
      if (hasCurrentLayout && activeCertId && window._hasExistingPdfUrl && window._savedFormFingerprint !== null && getCertFormFingerprint() === window._savedFormFingerprint) {
        pdfSaved = true;
        formModified = false;
        updateDockState();
        const reminder = document.getElementById('unsavedReminder');
        if (reminder) reminder.classList.remove('show');
        if (typeof UnsavedTracker !== 'undefined') UnsavedTracker.markSaved();
        if (window.frameElement) {
          window.frameElement.dispatchEvent(new CustomEvent('iframeSaveSuccess', {
            detail: {
              success: true,
              cert_id: parseInt(activeCertId, 10),
              cert_number: document.getElementById('certificateNumber')?.value || '',
              unchanged: true
            }
          }));
        }
        showLoaderSuccess('No changes detected — certificate is already saved! ✓');
        return;
      }

      showLoader('Saving certificate...');

      try {
        const { jsPDF } = window.jspdf;
        let doc = new jsPDF({ orientation: 'p', unit: 'mm', format: 'a4' });

        let details = safeGetFormDetails();
        const countSievesPages = window.INSTRUMENT_SLUG === 'sieves';
        if (countSievesPages) safeAddCertificateDetails(doc, details);
        if (hasNumberedCertificatePages()) {
          const response = await fetch(CERTIFICATE_CONFIG.apiBase + '/reserve_isi_cube_pages.php', {
            method: 'POST',
            headers: {
              'Content-Type': 'application/json',
              'X-CSRF-Token': SHREEJI_CONFIG.csrfToken,
            },
            body: JSON.stringify({
              cert_id: activeCertId || null,
              instrument_type: window.INSTRUMENT_SLUG,
              quantity: details.quantity,
              pdf_page_count: countSievesPages ? doc.internal.getNumberOfPages() : null,
              reservation: window.isiCubeReservation,
            }),
          });
          const reservation = await response.json();
          if (!reservation.success) throw new Error(reservation.message);
          window.isiCubeReservation = reservation.reservation;
          document.getElementById('certificateNumber').value = reservation.cert_number;
          document.getElementById('certificateNumber').dispatchEvent(new Event('input', { bubbles: true }));
          details = safeGetFormDetails();
          if (countSievesPages) doc = new jsPDF({ orientation: 'p', unit: 'mm', format: 'a4' });
        }
        safeAddCertificateDetails(doc, details);
        await applyLetterhead(doc);
        if (typeof addQRCodeToPDF === 'function') {
          addQRCodeToPDF(doc, details.certificateNumber);
        }

        const pdfBlob = doc.output('blob');
        const reader = new FileReader();
        
        reader.onload = async function(e) {
          const base64 = e.target.result;
          
          // Serialize all form inputs
          const formDataObj = {};
          const inputs = form.querySelectorAll('input, select, textarea');
          inputs.forEach(input => {
            if (input.id && input.type !== 'file' && input.type !== 'submit' && input.type !== 'button') {
              formDataObj[input.id] = window.INSTRUMENT_SLUG === 'isi_cube' && input.id === 'hasSerialNumbers'
                ? input.checked
                : input.value;
            }
          });

          // Check if editing an existing certificate
          const urlParams = new URLSearchParams(window.location.search);
          const certId = window.CURRENT_CERT_ID || urlParams.get('id');
          
          const payload = {
            cert_id: certId ? parseInt(certId, 10) : null,
            instrument_type: (function() {
              let slug = window.INSTRUMENT_SLUG;
              if (!slug) {
                try {
                  const pathParts = window.location.pathname.split('/');
                  const filename = pathParts[pathParts.length - 1];
                  slug = filename.replace('.php', '');
                  if (slug === 'cloud_cube') slug = 'cube_mould';
                } catch (e) {}
              }
              return slug || 'autolevel';
            })(),
            party_name: details.partyName || details.partyname,
            site_location: document.getElementById('siteLocation')?.value || '',
            calibration_date: document.getElementById('calibrationDate').value,
            next_due_date: document.getElementById('nextCalibrationDate').value,
            make: details.make,
            model_no: details.modelNo,
            serial_no: details.serialNo,
            capacity: details.capacity,
            size_val: details.size,
            quantity: details.quantity,
            cert_number: details.certificateNumber,
            cube_serials: details.serials || details.cube_serials || [],
            pdf_base64: base64,
            pdf_page_count: doc.internal.getNumberOfPages(),
            isi_cube_reservation: window.isiCubeReservation,
            form_data: formDataObj,
            csrf_token: (typeof SHREEJI_CONFIG !== 'undefined' ? SHREEJI_CONFIG.csrfToken : '')
          };

          try {
            if (typeof Loader !== 'undefined') Loader.show('Saving certificate...');
            const response = await fetch((typeof SHREEJI_CONFIG !== 'undefined' ? SHREEJI_CONFIG.apiBase : '/api') + '/save_certificates.php', {
              method: 'POST',
              headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': payload.csrf_token },
              body: JSON.stringify(payload)
            });
            const result = await response.json();

            if (result.success) {
              if (hasNumberedCertificatePages()) {
                window.isiCubeReservation = undefined;
                window.hasSavedNumberedCertificatePages = true;
              }
              if (result.cert_id) {
                window.CURRENT_CERT_ID = parseInt(result.cert_id, 10);
                if (!window.frameElement && window.history && typeof window.history.replaceState === 'function') {
                  const nextUrl = new URL(window.location.href);
                  nextUrl.searchParams.set('id', String(window.CURRENT_CERT_ID));
                  window.history.replaceState({}, '', nextUrl.toString());
                }
                const delBtn = document.getElementById('dockDeleteBtn');
                if (delBtn) delBtn.style.display = '';
              }
              window._savedFormFingerprint = getCertFormFingerprint();
              if (result.pdf_url) {
                window._hasExistingPdfUrl = true;
                window.hasSavedPdfPageCount = true;
              }
              updateCertificateTimestampsUI(result.created_at, result.updated_at);

              if (window.frameElement) {
                window.frameElement.dispatchEvent(new CustomEvent('iframeSaveSuccess', { detail: result }));
              }
              if (typeof UnsavedTracker !== 'undefined') UnsavedTracker.markSaved();
              if (typeof Loader !== 'undefined') Loader.success('Certificate Saved Successfully! 💾');

              pdfSaved = true;
              formModified = false;
              updateDockState();
              const reminder = document.getElementById('unsavedReminder');
              if (reminder) reminder.classList.remove('show');

              showLoaderSuccess('Certificate Saved Successfully! 💾');
            } else {
              throw new Error(result.message || 'Server rejected saving.');
            }
          } catch (error) {
            hideLoader();
            if (window.frameElement) {
              window.frameElement.dispatchEvent(new CustomEvent('iframeSaveError', { detail: error }));
            } else if (typeof Loader !== 'undefined') {
              Loader.error('Save failed: ' + error.message);
            } else {
              alert('Save failed: ' + error.message);
            }
            console.error('Saving failed:', error);
          }
        };

        reader.readAsDataURL(pdfBlob);
      } catch (error) {
        if (window.frameElement) {
          window.frameElement.dispatchEvent(new CustomEvent('iframeSaveError', { detail: error }));
        } else {
          alert('Could not save certificate: ' + error.message);
        }
        hideLoader();
      }
    });
  }

  // Run the prefill check on page load
  prefillForm();
});

// ── Delete Certificate Function ─────────────────────────────────────
async function deleteCertificate(certId, certNumber, callback) {
  const displayNo = certNumber ? ` "${certNumber}"` : '';
  if (!confirm(`Are you sure you want to delete certificate${displayNo}? This action cannot be undone.`)) {
    return false;
  }

  const csrfToken = (typeof SHREEJI_CONFIG !== 'undefined' && SHREEJI_CONFIG.csrfToken) ? SHREEJI_CONFIG.csrfToken : '';
  const apiBase = (typeof SHREEJI_CONFIG !== 'undefined' && SHREEJI_CONFIG.apiBase) ? SHREEJI_CONFIG.apiBase : '../api';

  if (typeof showLoader === 'function') showLoader('Deleting certificate...');

  try {
    const response = await fetch(`${apiBase}/delete_certificate.php`, {
      method: 'POST',
      headers: {
        'Content-Type': 'application/json',
        'X-CSRF-Token': csrfToken
      },
      body: JSON.stringify({ certificate_id: certId, csrf_token: csrfToken })
    });

    const data = await response.json();
    if (data.success) {
      if (typeof showLoaderSuccess === 'function') {
        showLoaderSuccess('Certificate deleted successfully!', () => {
          if (typeof callback === 'function') {
            callback(data);
          } else {
            window.location.reload();
          }
        });
      } else {
        alert('Certificate deleted successfully!');
        if (typeof callback === 'function') {
          callback(data);
        } else {
          window.location.reload();
        }
      }
    } else {
      if (typeof hideLoader === 'function') hideLoader();
      alert('Error deleting certificate: ' + (data.message || 'Unknown error'));
    }
  } catch (err) {
    if (typeof hideLoader === 'function') hideLoader();
    alert('Failed to connect to server: ' + err.message);
  }
}

// ── Export functions globally so templates can access them ──
window.toggleDock = toggleDock;
window.updateDockState = updateDockState;
window.goBackOrPromptSave = goBackOrPromptSave;
window.deleteCertificate = deleteCertificate;
window.calculateNextDate = calculateNextDate;
window.showLoader = showLoader;
window.hideLoader = hideLoader;
window.showLoaderSuccess = showLoaderSuccess;
window.preview = preview;
window.generatePDF = generatePDF;
window.generatePDFblankpg = generatePDFblankpg;
window.setupReadingsToggle = function(opts) {
  opts = opts || {};
  const toggleBtn = document.getElementById(opts.toggleBtnId || 'btnToggleRandomReadings');
  const rerollBtn = document.getElementById(opts.rerollBtnId || 'btnRerollRandomReadings');
  const checkboxEl = document.getElementById(opts.checkboxId || 'useRandomReadings');
  const fieldsBox = document.getElementById(opts.fieldsBoxId || 'readingsFieldsContainer');
  const visibleDisplay = opts.visibleDisplay || 'grid';
  const onIdeal = typeof opts.onIdeal === 'function' ? opts.onIdeal : () => {};
  const onRandom = typeof opts.onRandom === 'function' ? opts.onRandom : () => {};

  function applyState(isOn, mode) {
    if (checkboxEl) checkboxEl.checked = Boolean(isOn);
    if (toggleBtn) {
      toggleBtn.classList.toggle('is-active', Boolean(isOn));
      toggleBtn.setAttribute('aria-pressed', isOn ? 'true' : 'false');
    }
    if (rerollBtn) rerollBtn.style.display = isOn ? 'inline-flex' : 'none';
    if (fieldsBox) fieldsBox.style.display = isOn ? visibleDisplay : 'none';

    if (mode === 'random') {
      onRandom();
    } else if (mode === 'ideal') {
      onIdeal();
    }
  }

  if (toggleBtn) {
    toggleBtn.addEventListener('click', () => {
      const currentlyOn = checkboxEl ? checkboxEl.checked : toggleBtn.classList.contains('is-active');
      const nextOn = !currentlyOn;
      applyState(nextOn, nextOn ? 'random' : 'ideal');
    });
  }

  if (rerollBtn) {
    rerollBtn.addEventListener('click', () => {
      onRandom();
    });
  }

  window.syncReadingsToggleState = function(isSavedEdit, formData) {
    if (!isSavedEdit) {
      applyState(false, 'ideal');
      return;
    }
    let shouldOpen = false;
    if (formData && Object.prototype.hasOwnProperty.call(formData, 'useRandomReadings')) {
      shouldOpen = Boolean(formData.useRandomReadings);
    } else if (typeof opts.detectCustom === 'function') {
      shouldOpen = Boolean(opts.detectCustom(formData));
    }
    applyState(shouldOpen, 'init');
  };

  const urlParams = new URLSearchParams(window.location.search);
  if (!urlParams.get('id')) {
    applyState(false, 'ideal');
  }
};

window.printBlankCertificate = printBlankCertificate;
window.sharePDF = sharePDF;
