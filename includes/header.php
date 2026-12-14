<?php
// includes/header.php  — include at top of every page
// Usage: include __DIR__ . '/includes/header.php';
//   Set $pageTitle before including.
//   Set $activePage = 'home'|'dashboard'|'contact' etc.

$pageTitle  = $pageTitle  ?? 'Calibration Management System';
$activePage = $activePage ?? '';
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no, viewport-fit=cover">
  <meta name="description" content="Calibration Management System – Calibration Certificate Generator">
  <meta name="theme-color" content="#00796b">
  <meta name="mobile-web-app-capable" content="yes">
  <meta name="apple-mobile-web-app-capable" content="yes">
  <meta name="apple-mobile-web-app-status-bar-style" content="default">
  <title><?= htmlspecialchars($pageTitle) ?> | Calibration Management System</title>
  <link rel="icon" href="<?= APP_URL ?>/assets/images/brand-logo.png?v=<?= filemtime(__DIR__ . '/../assets/images/brand-logo.png') ?>" type="image/png" sizes="512x512">
  <link rel="shortcut icon" href="<?= APP_URL ?>/favicon.ico?v=<?= filemtime(__DIR__ . '/../favicon.ico') ?>">
  <link rel="apple-touch-icon" sizes="512x512" href="<?= APP_URL ?>/assets/images/brand-logo.png?v=<?= filemtime(__DIR__ . '/../assets/images/brand-logo.png') ?>">
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap">
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
  <link rel="stylesheet" href="<?= APP_URL ?>/assets/css/style.css?v=<?= filemtime(__DIR__ . '/../assets/css/style.css') ?>">
  <link rel="stylesheet" href="<?= APP_URL ?>/assets/css/general.css?v=<?= filemtime(__DIR__ . '/../assets/css/general.css') ?>">
  <!-- jsPDF -->
  <script src="https://cdnjs.cloudflare.com/ajax/libs/jspdf/2.5.1/jspdf.umd.min.js"></script>
  <script src="https://cdnjs.cloudflare.com/ajax/libs/jspdf-autotable/3.5.14/jspdf.plugin.autotable.min.js"></script>
  <!-- QR Code (certificate verification stamps) -->
  <script src="https://cdnjs.cloudflare.com/ajax/libs/qrcodejs/1.0.0/qrcode.min.js"></script>
  <!-- docx (only loaded where needed) -->
<?php
require_once __DIR__ . '/master_instruments.php';
$masterInstDict = getMasterInstruments();
$expiringMasters = isFullyAuthenticated() ? checkMasterInstrumentsExpiration(60) : [];
?>
  <!-- Config for JS -->
  <script>
    const SHREEJI_CONFIG = {
      apiBase:          '<?= APP_URL ?>/api',
      cloudName:        '<?= CLOUDINARY_CLOUD_NAME ?>',
      cloudinaryPreset: '<?= CLOUDINARY_UPLOAD_PRESET ?>',
      appUrl:           '<?= APP_URL ?>',
      csrfToken:        '<?= htmlspecialchars(csrfToken()) ?>',
    };
    // Centralized Master Instruments Data
    window.MASTER_INSTRUMENTS = <?= json_encode($masterInstDict, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) ?>;
  </script>
  <script src="<?= APP_URL ?>/assets/js/master-instruments.js"></script>
  <script>
    // Set window.SHREEJI_DEBUG = true in browser console to enable debug logging.
    window.SHREEJI_DEBUG = false;
    
    // Dynamic PDF Company Name
    window.PDF_COMPANY_NAME = localStorage.getItem('pdfCompanyName') || 'SHREEJI INSTRUMENTS';
    
    // Global Document Preview Modal Setup
    window.showGlobalPreviewModal = function(pdfUrl, onConfirmSave) {
      let modalOverlay = document.getElementById('globalPreviewModal');
      if (!modalOverlay) {
        modalOverlay = document.createElement('div');
        modalOverlay.id = 'globalPreviewModal';
        modalOverlay.className = 'preview-modal-overlay';
        modalOverlay.innerHTML = `
          <div class="preview-modal">
            <div class="preview-modal-header" style="display: flex; align-items: center; justify-content: space-between;">
              <h3><i class="fas fa-file-pdf"></i> Document Preview</h3>
              <div style="display: flex; align-items: center; gap: 10px;">
                <a id="previewDownloadBtn" href="#" download="Combined_Certificates.pdf" style="display: none; background:#0284c7; color:#fff; text-decoration:none; padding:7px 14px; border-radius:6px; font-weight:700; font-size:13px; align-items:center; gap:6px;"><i class="fas fa-download"></i> Download PDF</a>
                <div id="previewConfirmContainer" style="display: none;"></div>
                <button class="preview-modal-close" onclick="closeGlobalPreviewModal()"><i class="fas fa-times"></i></button>
              </div>
            </div>
            <div class="preview-modal-body">
              <iframe id="globalPreviewIframe" src=""></iframe>
            </div>
          </div>
        `;
        document.body.appendChild(modalOverlay);
        
        // Add close function globally
        window.closeGlobalPreviewModal = function() {
          const overlay = document.getElementById('globalPreviewModal');
          if (overlay) {
            overlay.classList.remove('show');
            setTimeout(() => {
              const iframeEl = document.getElementById('globalPreviewIframe');
              if (iframeEl) iframeEl.src = 'about:blank';
              if (window._activePreviewBlobUrl) {
                try { URL.revokeObjectURL(window._activePreviewBlobUrl); } catch (e) {}
                window._activePreviewBlobUrl = null;
              }
              const confirmContainer = document.getElementById('previewConfirmContainer');
              if (confirmContainer) {
                confirmContainer.style.display = 'none';
                confirmContainer.innerHTML = '';
              }
            }, 300);
          }
        };
        
        // Close on overlay click
        modalOverlay.addEventListener('click', function(e) {
          if (e.target === modalOverlay) {
            window.closeGlobalPreviewModal();
          }
        });
      }

      if (window._activePreviewBlobUrl && window._activePreviewBlobUrl !== pdfUrl) {
        try { URL.revokeObjectURL(window._activePreviewBlobUrl); } catch (e) {}
      }
      window._activePreviewBlobUrl = (typeof pdfUrl === 'string' && pdfUrl.startsWith('blob:')) ? pdfUrl : null;

      document.getElementById('globalPreviewIframe').src = pdfUrl;
      const dlBtn = document.getElementById('previewDownloadBtn');
      const confirmContainer = document.getElementById('previewConfirmContainer');
      if (confirmContainer) {
        if (typeof onConfirmSave === 'function') {
          if (dlBtn) dlBtn.style.display = 'none';
          confirmContainer.style.display = 'block';
          confirmContainer.innerHTML = `<button id="previewConfirmSaveBtn" style="background:#00796b; color:#fff; border:none; padding:7px 15px; border-radius:6px; font-weight:700; font-size:13px; cursor:pointer; display:flex; align-items:center; gap:6px;"><i class="fas fa-save"></i> Confirm & Save All</button>`;
          const confirmBtn = document.getElementById('previewConfirmSaveBtn');
          if (confirmBtn) {
            confirmBtn.onclick = function() {
              window.closeGlobalPreviewModal();
              onConfirmSave();
            };
          }
        } else {
          confirmContainer.style.display = 'none';
          confirmContainer.innerHTML = '';
          if (dlBtn && pdfUrl) {
            dlBtn.href = pdfUrl;
            dlBtn.style.display = 'inline-flex';
          }
        }
      }
      
      // Trigger animation
      setTimeout(() => modalOverlay.classList.add('show'), 10);
    };
    // ── Global Custom Autocomplete ──
    document.addEventListener('DOMContentLoaded', async () => {
      const nameInput = document.getElementById('partyName') || document.getElementById('parentCompanyName');
      const locInput = document.getElementById('siteLocation') || document.getElementById('parentSiteLocation');
      
      if (!nameInput) return;

      // Turn off native autocomplete
      nameInput.setAttribute('autocomplete', 'off');

      // Wrap the input if it's not already wrapped
      if (!nameInput.parentElement.classList.contains('autocomplete-wrapper')) {
        const wrapper = document.createElement('div');
        wrapper.className = 'autocomplete-wrapper';
        nameInput.parentNode.insertBefore(wrapper, nameInput);
        wrapper.appendChild(nameInput);
      }
      
      const wrapper = nameInput.parentElement;
      let dropdown = wrapper.querySelector('.autocomplete-dropdown');
      if (!dropdown) {
        dropdown = document.createElement('div');
        dropdown.className = 'autocomplete-dropdown';
        wrapper.appendChild(dropdown);
      }

      let companiesList = [];
      try {
        const res = await fetch(SHREEJI_CONFIG.apiBase + '/get_parties_try.php?t=' + Date.now());
        const data = await res.json();
        if (data.success && data.parties) {
          companiesList = data.parties;
        }
      } catch (err) {
        if (window.SHREEJI_DEBUG) console.error('Failed to load companies autocomplete:', err);
      }

      // ── Inline Company Edit Button & Modal (Top-Level Pages Only) ──
      const isEmbeddedView = window.location.search.includes('embed=true') || window.self !== window.top;
      let selectedCompanyId = 0;
      let selectedCompanyName = '';
      let inlineEditBtn = null;

      function findCompanyByName(rawVal) {
        const needle = String(rawVal || '').trim().toLowerCase();
        if (!needle) return null;
        return companiesList.find(c => String(c.name || '').trim().toLowerCase() === needle && Number(c.id) > 0) || null;
      }

      function syncInlineEditButtonState() {
        if (!inlineEditBtn) return;
        const currentVal = String(nameInput.value || '').trim().toLowerCase();
        if (selectedCompanyId > 0 && selectedCompanyName.trim().toLowerCase() === currentVal) {
          inlineEditBtn.disabled = false;
          inlineEditBtn.setAttribute('aria-disabled', 'false');
          return;
        }
        const matched = findCompanyByName(nameInput.value);
        if (matched) {
          selectedCompanyId = Number(matched.id);
          selectedCompanyName = matched.name;
          inlineEditBtn.disabled = false;
          inlineEditBtn.setAttribute('aria-disabled', 'false');
        } else {
          selectedCompanyId = 0;
          selectedCompanyName = '';
          inlineEditBtn.disabled = true;
          inlineEditBtn.setAttribute('aria-disabled', 'true');
        }
      }

      window.setSelectedCompanyForInlineEdit = function(id, name) {
        const numId = Number(id) || 0;
        if (numId > 0) {
          selectedCompanyId = numId;
          selectedCompanyName = String(name || nameInput.value || '');
        }
        syncInlineEditButtonState();
      };

      function isValidClientGstin(gst) {
        const g = String(gst || '').trim().toUpperCase();
        if (!/^[0-9]{2}[A-Z]{5}[0-9]{4}[A-Z]{1}[1-9A-Z]{1}Z[0-9A-Z]{1}$/.test(g)) return false;
        const sc = parseInt(g.slice(0, 2), 10);
        if (sc < 1 || (sc > 38 && sc !== 97 && sc !== 99)) return false;
        const chars = '0123456789ABCDEFGHIJKLMNOPQRSTUVWXYZ';
        let sum = 0;
        for (let i = 0; i < 14; i++) {
          const cp = chars.indexOf(g[i]);
          if (cp < 0) return false;
          const prod = cp * (i % 2 === 0 ? 1 : 2);
          sum += Math.floor(prod / 36) + (prod % 36);
        }
        const checkCp = (36 - (sum % 36)) % 36;
        return g[14] === chars[checkCp];
      }

      if (!isEmbeddedView) {
        const inlineStyle = document.createElement('style');
        inlineStyle.textContent = `
          .company-input-action-row { display: flex; align-items: stretch; gap: 0.45rem; width: 100%; }
          .company-input-action-row > .autocomplete-wrapper { flex: 1 1 auto; min-width: 0; }
          .inline-company-edit-btn {
            flex: 0 0 auto; width: 42px; min-height: 40px; border: 1.5px solid #00796b; border-radius: 6px;
            background: #e6f4f1; color: #00695c; cursor: pointer; display: inline-flex; align-items: center;
            justify-content: center; font-size: 0.9rem; transition: all 0.15s ease;
          }
          .inline-company-edit-btn:hover:not(:disabled) { background: #00796b; color: #ffffff; }
          .inline-company-edit-btn:disabled {
            background: #f1f5f9; border-color: #cbd5e1; color: #94a3b8; cursor: not-allowed; opacity: 0.7;
          }
          .ice-modal-bg {
            display: none; position: fixed; inset: 0; background: rgba(15, 23, 42, 0.55); z-index: 98000;
            align-items: center; justify-content: center; padding: 1rem; backdrop-filter: blur(2px);
          }
          .ice-modal-bg.open { display: flex; }
          .ice-modal {
            background: #ffffff; width: 100%; max-width: 470px; border-radius: 12px; border: 1.5px solid #cbd5e1;
            box-shadow: 0 20px 45px rgba(0,0,0,0.22); overflow: hidden;
          }
          .ice-modal-head {
            background: #00796b; color: #ffffff; padding: 0.9rem 1.15rem; display: flex;
            align-items: center; justify-content: space-between; gap: 0.5rem;
          }
          .ice-modal-head h4 { margin: 0; font-size: 1rem; font-weight: 700; display: flex; align-items: center; gap: 0.5rem; color: #fff; }
          .ice-modal-close {
            background: rgba(255,255,255,0.18); border: none; color: #fff; width: 28px; height: 28px;
            border-radius: 6px; cursor: pointer; font-size: 1rem; display: inline-flex; align-items: center; justify-content: center;
          }
          .ice-modal-body { padding: 1.15rem; }
          .ice-field { margin-bottom: 0.85rem; }
          .ice-field label { display: block; font-size: 0.78rem; font-weight: 700; text-transform: uppercase; letter-spacing: 0.4px; color: #334155; margin-bottom: 0.35rem; }
          .ice-field input {
            width: 100%; box-sizing: border-box; padding: 0.65rem 0.75rem; border: 1.5px solid #cbd5e1;
            border-radius: 6px; font-size: 0.95rem; color: #1e293b; background: #fff;
          }
          .ice-field input:focus { outline: none; border-color: #00796b; box-shadow: 0 0 0 3px rgba(0,121,107,0.1); }
          .ice-err {
            display: none; background: #fef2f2; border: 1px solid #fecaca; color: #991b1b;
            padding: 0.6rem 0.75rem; border-radius: 6px; font-size: 0.85rem; font-weight: 600; margin-bottom: 0.85rem;
          }
          .ice-modal-foot { display: flex; justify-content: flex-end; gap: 0.6rem; margin-top: 1rem; }
          .ice-btn {
            padding: 0.6rem 1.05rem; border-radius: 6px; font-size: 0.88rem; font-weight: 700; cursor: pointer; border: none;
          }
          .ice-btn-cancel { background: #f1f5f9; color: #334155; border: 1px solid #cbd5e1; }
          .ice-btn-save { background: #00796b; color: #ffffff; }
          .ice-btn-save:disabled { opacity: 0.6; cursor: not-allowed; }
        `;
        document.head.appendChild(inlineStyle);

        const actionRow = document.createElement('div');
        actionRow.className = 'company-input-action-row';
        wrapper.parentNode.insertBefore(actionRow, wrapper);
        actionRow.appendChild(wrapper);

        inlineEditBtn = document.createElement('button');
        inlineEditBtn.type = 'button';
        inlineEditBtn.id = 'inlineCompanyEditBtn';
        inlineEditBtn.className = 'inline-company-edit-btn';
        inlineEditBtn.title = 'Edit Company Details';
        inlineEditBtn.setAttribute('aria-label', 'Edit Company Details');
        inlineEditBtn.disabled = true;
        inlineEditBtn.innerHTML = '<i class="fas fa-pen"></i>';
        actionRow.appendChild(inlineEditBtn);

        const modalBg = document.createElement('div');
        modalBg.id = 'inlineCompanyEditModal';
        modalBg.className = 'ice-modal-bg';
        modalBg.innerHTML = `
          <div class="ice-modal" role="dialog" aria-modal="true" aria-labelledby="iceModalTitle">
            <div class="ice-modal-head">
              <h4 id="iceModalTitle"><i class="fas fa-pen"></i> Edit Company Details</h4>
              <button type="button" class="ice-modal-close" id="iceCloseX" aria-label="Close">&times;</button>
            </div>
            <div class="ice-modal-body">
              <div class="ice-err" id="iceErrorBox"></div>
              <form id="inlineCompanyEditForm" novalidate>
                <input type="hidden" id="iceCompanyId" value="0">
                <div class="ice-field">
                  <label for="iceName">Company Name *</label>
                  <input type="text" id="iceName" maxlength="200" required>
                </div>
                <div class="ice-field">
                  <label for="iceEmail">Email Address</label>
                  <input type="email" id="iceEmail" maxlength="254" placeholder="Optional">
                </div>
                <div class="ice-field">
                  <label for="iceContact">Contact Number</label>
                  <input type="text" id="iceContact" maxlength="30" placeholder="Optional (e.g., +91 98765 43210)">
                </div>
                <div class="ice-field">
                  <label for="iceGst">GST Number</label>
                  <input type="text" id="iceGst" maxlength="15" placeholder="Optional (15-character GSTIN)" style="text-transform:uppercase;">
                </div>
                <div class="ice-modal-foot">
                  <button type="button" class="ice-btn ice-btn-cancel" id="iceCancelBtn">Cancel</button>
                  <button type="submit" class="ice-btn ice-btn-save" id="iceSaveBtn">Save Changes</button>
                </div>
              </form>
            </div>
          </div>
        `;
        document.body.appendChild(modalBg);

        const iceErr = document.getElementById('iceErrorBox');
        const iceId = document.getElementById('iceCompanyId');
        const iceName = document.getElementById('iceName');
        const iceEmail = document.getElementById('iceEmail');
        const iceContact = document.getElementById('iceContact');
        const iceGst = document.getElementById('iceGst');
        const iceSaveBtn = document.getElementById('iceSaveBtn');
        const iceForm = document.getElementById('inlineCompanyEditForm');

        iceGst.addEventListener('input', () => {
          iceGst.value = iceGst.value.toUpperCase().replace(/\s+/g, '');
        });

        function closeInlineEditModal() {
          modalBg.classList.remove('open');
          iceErr.style.display = 'none';
        }
        document.getElementById('iceCloseX').addEventListener('click', closeInlineEditModal);
        document.getElementById('iceCancelBtn').addEventListener('click', closeInlineEditModal);
        modalBg.addEventListener('click', (e) => {
          if (e.target === modalBg) closeInlineEditModal();
        });
        document.addEventListener('keydown', (e) => {
          if (e.key === 'Escape' && modalBg.classList.contains('open')) closeInlineEditModal();
        });

        inlineEditBtn.addEventListener('click', async () => {
          if (!selectedCompanyId) return;
          iceErr.style.display = 'none';
          inlineEditBtn.disabled = true;
          try {
            const res = await fetch(SHREEJI_CONFIG.apiBase + '/company_inline.php?id=' + encodeURIComponent(selectedCompanyId), {
              headers: { 'Accept': 'application/json' }
            });
            const data = await res.json();
            if (!data.success || !data.company) {
              throw new Error(data.message || 'Could not load company details.');
            }
            iceId.value = data.company.id;
            iceName.value = data.company.name || '';
            iceEmail.value = data.company.email || '';
            iceContact.value = data.company.contact_no || '';
            iceGst.value = (data.company.gst_no || '').toUpperCase();
            modalBg.classList.add('open');
            iceName.focus();
          } catch (err) {
            if (typeof Toast !== 'undefined') Toast.error(err.message || 'Could not load company details.');
            else alert(err.message || 'Could not load company details.');
          } finally {
            syncInlineEditButtonState();
          }
        });

        let _isSavingInline = false;
        iceForm.addEventListener('submit', async (e) => {
          e.preventDefault();
          if (_isSavingInline) return;
          iceErr.style.display = 'none';

          const nameVal = iceName.value.trim();
          const emailVal = iceEmail.value.trim();
          const contactVal = iceContact.value.trim();
          const gstVal = iceGst.value.trim().toUpperCase();

          if (!nameVal) {
            iceErr.textContent = 'Company Name is required.';
            iceErr.style.display = 'block';
            iceName.focus();
            return;
          }
          if (emailVal && !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(emailVal)) {
            iceErr.textContent = 'Please enter a valid email address.';
            iceErr.style.display = 'block';
            iceEmail.focus();
            return;
          }
          if (contactVal) {
            const digits = contactVal.replace(/\D+/g, '');
            if (!/^[+]?[0-9][0-9\s\-().]{4,29}$/.test(contactVal) || digits.length < 7 || digits.length > 15) {
              iceErr.textContent = 'Contact number must contain 7–15 digits (optional +, spaces, hyphens).';
              iceErr.style.display = 'block';
              iceContact.focus();
              return;
            }
          }
          if (gstVal && !isValidClientGstin(gstVal)) {
            iceErr.textContent = 'Please enter a valid 15-character Indian GSTIN.';
            iceErr.style.display = 'block';
            iceGst.focus();
            return;
          }

          _isSavingInline = true;
          iceSaveBtn.disabled = true;
          iceSaveBtn.textContent = 'Saving...';

          try {
            const res = await fetch(SHREEJI_CONFIG.apiBase + '/company_inline.php', {
              method: 'POST',
              headers: {
                'Content-Type': 'application/json',
                'Accept': 'application/json',
                'X-CSRF-Token': SHREEJI_CONFIG.csrfToken
              },
              body: JSON.stringify({
                id: Number(iceId.value),
                name: nameVal,
                email: emailVal,
                contact_no: contactVal,
                gst_no: gstVal,
                csrf_token: SHREEJI_CONFIG.csrfToken
              })
            });
            const data = await res.json();
            if (!data.success || !data.company) {
              iceErr.textContent = data.message || 'Could not update company details.';
              iceErr.style.display = 'block';
              return;
            }

            const updated = data.company;
            const prevId = Number(updated.id);
            let matchedInCache = false;
            companiesList.forEach(item => {
              if (Number(item.id) === prevId) {
                item.name = updated.name;
                matchedInCache = true;
              }
            });
            if (!matchedInCache) {
              companiesList.push({ id: prevId, name: updated.name, site_location: updated.address || '' });
            }
            selectedCompanyId = prevId;
            selectedCompanyName = updated.name;

            // Update only the company name field & propagate to iframes without altering other form state
            if (nameInput.value !== updated.name) {
              nameInput.value = updated.name;
              _ignoreNextInput = true;
              nameInput.dispatchEvent(new Event('input', { bubbles: true }));
              nameInput.dispatchEvent(new Event('change', { bubbles: true }));
            }
            syncInlineEditButtonState();
            closeInlineEditModal();

            if (typeof Toast !== 'undefined') Toast.success(data.message || 'Company details updated successfully.');
          } catch (err) {
            iceErr.textContent = err.message || 'Network error while updating company details.';
            iceErr.style.display = 'block';
          } finally {
            _isSavingInline = false;
            iceSaveBtn.disabled = false;
            iceSaveBtn.textContent = 'Save Changes';
          }
        });

        syncInlineEditButtonState();
      }

      let _ignoreNextInput = false;

      const renderDropdown = function() {
        if (_ignoreNextInput) return;
        const query = nameInput.value.toLowerCase().trim();
        dropdown.innerHTML = '';
        
        let matches = [];
        if (query.length === 0) {
          matches = companiesList;
        } else {
          const startsWithMatches = [];
          const containsMatches = [];
          companiesList.forEach(item => {
            const nameLower = item.name.toLowerCase();
            if (nameLower.startsWith(query)) {
              startsWithMatches.push(item);
            } else if (nameLower.includes(query)) {
              containsMatches.push(item);
            }
          });
          matches = startsWithMatches.concat(containsMatches);
        }
        
        if (matches.length === 0) {
          dropdown.classList.remove('active');
          return;
        }
        
        matches.forEach(item => {
          const div = document.createElement('div');
          div.className = 'autocomplete-item';
          
          const nameSpan = document.createElement('span');
          nameSpan.textContent = item.name;
          div.appendChild(nameSpan);
          
          if (item.site_location) {
            const locTag = document.createElement('span');
            locTag.className = 'loc-tag';
            locTag.textContent = item.site_location;
            div.appendChild(locTag);
          }
          
          // Handle both mousedown and touchstart for instant mobile response
          const selectItem = function(e) {
            e.preventDefault(); // Prevent input from losing focus immediately
            nameInput.value = item.name;
            if (locInput) locInput.value = item.site_location || '';
            selectedCompanyId = Number(item.id) || 0;
            selectedCompanyName = item.name || '';
            syncInlineEditButtonState();
            dropdown.classList.remove('active');
            nameInput.blur(); // Force keyboard to hide on mobile
            
            _ignoreNextInput = true;
            nameInput.dispatchEvent(new Event('input', { bubbles: true }));
            if (locInput) locInput.dispatchEvent(new Event('input', { bubbles: true }));
          };
          div.addEventListener('mousedown', selectItem);
          div.addEventListener('touchstart', selectItem, {passive: false});
          
          dropdown.appendChild(div);
        });
        
        dropdown.classList.add('active');
      };

      let _acDebounce;
      nameInput.addEventListener('input', () => {
        if (_ignoreNextInput) {
          _ignoreNextInput = false;
          syncInlineEditButtonState();
          return;
        }
        syncInlineEditButtonState();
        clearTimeout(_acDebounce);
        _acDebounce = setTimeout(renderDropdown, 280);
      });
      
      nameInput.addEventListener('focus', renderDropdown);
      nameInput.addEventListener('click', renderDropdown);
      
      // Auto hide when clicking outside or losing focus
      nameInput.addEventListener('blur', () => {
        setTimeout(() => dropdown.classList.remove('active'), 200);
      });


      let _acIndex = -1;
      nameInput.addEventListener('keydown', function(e) {
        const items = dropdown.querySelectorAll('.autocomplete-item');
        if (!dropdown.classList.contains('active') || items.length === 0) return;

        if (e.key === 'ArrowDown') {
          e.preventDefault();
          _acIndex = Math.min(_acIndex + 1, items.length - 1);
        } else if (e.key === 'ArrowUp') {
          e.preventDefault();
          _acIndex = Math.max(_acIndex - 1, -1);
        } else if (e.key === 'Enter' && _acIndex >= 0) {
          e.preventDefault();
          items[_acIndex]?.dispatchEvent(new MouseEvent('mousedown'));
          _acIndex = -1;
          return;
        } else if (e.key === 'Escape') {
          dropdown.classList.remove('active');
          _acIndex = -1;
          return;
        } else {
          return;
        }
        items.forEach((el, i) => el.classList.toggle('autocomplete-item--active', i === _acIndex));
        if (_acIndex >= 0) items[_acIndex].scrollIntoView({ block: 'nearest' });
      });

      document.addEventListener('click', function(e) {
        if (!nameInput.contains(e.target) && !dropdown.contains(e.target)) {
          dropdown.classList.remove('active');
          _acIndex = -1;
        }
      });
    });
  </script>
<?php
$isEmbed = isset($_GET['embed']) && $_GET['embed'] === 'true';
?>
<?php if (!$isEmbed): ?>
  <style>
  /* Global Page Transition Skeleton Loader */
  #global-page-skeleton {
    position: fixed;
    top: 0;
    left: 0;
    width: 100vw;
    height: 100vh;
    background-color: #f0f2f5;
    z-index: 99999;
    display: flex;
    flex-direction: column;
    transition: opacity 0.4s ease, visibility 0.4s ease;
    pointer-events: none;
  }
  #global-page-skeleton.hidden {
    opacity: 0;
    visibility: hidden;
  }
  /* Skeleton Header */
  .skeleton-header {
    height: 60px;
    background-color: #ffffff;
    box-shadow: 0 1px 3px rgba(0,0,0,0.1);
    display: flex;
    align-items: center;
    padding: 0 20px;
    gap: 15px;
  }
  .skeleton-logo {
    width: 40px;
    height: 40px;
    border-radius: 50%;
    background: #e0e0e0;
    animation: shimmer 1.5s infinite linear;
  }
  .skeleton-title {
    width: 250px;
    height: 20px;
    border-radius: 4px;
    background: #e0e0e0;
    animation: shimmer 1.5s infinite linear;
  }
  /* Skeleton Body */
  .skeleton-body {
    flex: 1;
    padding: 40px 20px;
    display: flex;
    justify-content: center;
  }
  .skeleton-card {
    width: 100%;
    max-width: 800px;
    background: #ffffff;
    border-radius: 8px;
    box-shadow: 0 2px 8px rgba(0,0,0,0.05);
    padding: 30px;
    display: flex;
    flex-direction: column;
    gap: 20px;
  }
  .skeleton-line {
    height: 20px;
    border-radius: 4px;
    background: #e0e0e0;
    animation: shimmer 1.5s infinite linear;
  }
  .skeleton-line.short { width: 40%; }
  .skeleton-line.medium { width: 70%; }
  .skeleton-line.long { width: 100%; height: 60px; }
  
  @keyframes shimmer {
    0% { background-color: #e0e0e0; }
    50% { background-color: #f5f5f5; }
    100% { background-color: #e0e0e0; }
  }
  </style>
<?php endif; ?>
</head>
<body class="<?= $isEmbed ? 'embed-mode' : '' ?>">

<?php if (!$isEmbed): ?>
  <?php
    $currentScript  = $_SERVER['SCRIPT_FILENAME'] ?? '';
    $resolvedScript = $currentScript !== '' ? realpath($currentScript) : false;
    $pageUpdateToken = ($resolvedScript !== false && is_file($resolvedScript))
        ? (hash_file('sha256', $resolvedScript) ?: '')
        : '';
    $pageScriptId = $_SERVER['SCRIPT_NAME'] ?? ($_SERVER['PHP_SELF'] ?? '');
  ?>
  <!-- Page Update Notification Bar -->
  <div id="pageUpdateNotificationBar" class="page-update-bar" style="display: none;">
    <div class="page-update-content">
      <span class="page-update-badge"><i class="fas fa-sparkles"></i> Update Applied</span>
      <span class="page-update-text">An update has been made to this page.</span>
    </div>
    <button type="button" class="page-update-close-btn" onclick="dismissPageUpdateBar()" aria-label="Close notification">&times;</button>
  </div>
  <script>
    (function() {
      const pageToken = <?= json_encode($pageUpdateToken) ?>;
      const scriptId = <?= json_encode($pageScriptId) ?>;

      window.dismissPageUpdateBar = function() {
        const bar = document.getElementById('pageUpdateNotificationBar');
        if (bar) {
          bar.style.animation = 'slideUpUpdateBar 0.3s ease-in forwards';
          setTimeout(() => { bar.style.display = 'none'; }, 300);
        }
      };

      if (!pageToken || !scriptId) return;

      const storageKey = 'page_code_hash_' + scriptId;
      let lastSeen = null;
      try {
        lastSeen = localStorage.getItem(storageKey);
      } catch (e) {
        return;
      }

      if (lastSeen === null) {
        try { localStorage.setItem(storageKey, pageToken); } catch (e) {}
      } else if (lastSeen !== pageToken) {
        document.addEventListener('DOMContentLoaded', function() {
          const bar = document.getElementById('pageUpdateNotificationBar');
          if (bar) {
            bar.style.display = 'flex';
            try { localStorage.setItem(storageKey, pageToken); } catch (e) {}
          }
        });
      }
    })();
  </script>

  <!-- Global Skeleton Loader -->
  <div id="global-page-skeleton">
    <div class="skeleton-header">
      <div class="skeleton-logo"></div>
      <div class="skeleton-title"></div>
    </div>
    <div class="skeleton-body">
      <div class="skeleton-card">
        <div class="skeleton-line short"></div>
        <div class="skeleton-line medium"></div>
        <div class="skeleton-line long"></div>
        <div class="skeleton-line medium"></div>
        <div class="skeleton-line long"></div>
      </div>
    </div>
  </div>
  <script>
    // Fade out skeleton once page is fully loaded
    window.addEventListener('load', () => {
      const skeleton = document.getElementById('global-page-skeleton');
      if (skeleton) skeleton.classList.add('hidden');
    });

    // Fade in skeleton when navigating away to simulate SPA transition
    window.addEventListener('beforeunload', () => {
      const skeleton = document.getElementById('global-page-skeleton');
      if (skeleton) skeleton.classList.remove('hidden');
    });
  </script>
<?php endif; ?>

<?php if ($isEmbed): ?>
  <!-- Embed Mode specific overrides -->
  <style>
    .nav-sidebar, .nav-sidebar-toggle, .mobile-nav-toggle, .mobile-nav-drawer, .mobile-nav-backdrop, footer, .back-button, .side-dock { display: none !important; }
    body { background: #ffffff !important; padding: 1.5rem !important; min-height: auto !important; padding-bottom: 0 !important; }
    .page-wrapper, .container { margin: 0 !important; padding: 0 !important; max-width: 100% !important; box-shadow: none !important; background: transparent !important; }
    .form-card, .card { box-shadow: none !important; border: none !important; padding: 1rem 0 !important; }
    h2.centered { display: none !important; }
  </style>
<?php endif; ?>

<!-- ── Loader Overlay ──────────────────────────────────── -->
<div class="loader-overlay" id="loaderOverlay">
  <div class="loader-card">
    <div class="loader-progress-box" id="loaderSpinner">
      <div class="loader-progress-track">
        <div class="loader-progress-bar"></div>
      </div>
    </div>
    <div id="loaderTick" style="display:none; flex-direction:column; align-items:center; gap:.75rem;">
      <svg class="tick-svg" width="64" height="64" viewBox="0 0 70 70">
        <circle cx="35" cy="35" r="32" fill="none" stroke="#22b55d" stroke-width="5"/>
        <polyline points="22,38 32,48 50,28" fill="none" stroke="#22b55d" stroke-width="6"
                  stroke-linecap="round" stroke-linejoin="round"/>
      </svg>
      <button class="loader-ok-btn" id="loaderOkBtn">OK</button>
    </div>
    <p class="loader-text" id="loaderText">Processing…</p>
  </div>
</div>

<?php if (!$isEmbed): ?>
  <!-- ── Top Brand Header ────────────────────────────────────── -->
  <header class="top-brand-header">
    <a href="<?= APP_URL ?>/index.php" class="top-brand-header__left" style="text-decoration: none; display: flex; align-items: center; gap: 0.8rem;">
      <img src="<?= APP_URL ?>/assets/images/brand-logo.png?v=<?= filemtime(__DIR__ . '/../assets/images/brand-logo.png') ?>" alt="Calibration Management System Logo" class="top-brand-header__logo">
      <span class="top-brand-header__title">Calibration Management System</span>
    </a>
    <div class="top-brand-header__right">
      <a href="<?= APP_URL ?>/verify.php" class="top-brand-header__link" style="margin-right: 1.25rem;">
        <i class="fas fa-qrcode"></i> Verify Certificate
      </a>
      <?php if (isFullyAuthenticated()): ?>
        <?php if (($_SESSION['user']['role'] ?? '') === 'admin'): ?>
          <a href="<?= APP_URL ?>/admin.php" class="top-brand-header__link" style="margin-right: 1.25rem; color: #fef08a !important; font-weight: 700;">
            <i class="fas fa-shield-alt"></i> Admin Panel
          </a>
          <a href="<?= APP_URL ?>/admin_companies.php" class="top-brand-header__link" style="margin-right: 1.25rem; color: #fef08a !important; font-weight: 700;">
            <i class="fas fa-building"></i> Companies
          </a>
        <?php endif; ?>
        <a href="<?= APP_URL ?>/master_instruments_manager.php" class="top-brand-header__link" style="margin-right: 1.25rem;">
          <i class="fas fa-tools"></i> Master Instruments
        </a>
        <a href="<?= APP_URL ?>/dashboard.php" class="top-brand-header__link" style="margin-right: 1.25rem;">
          <i class="fas fa-chart-line"></i> Dashboard
        </a>
        <a href="<?= APP_URL ?>/settings.php" class="top-brand-header__link">
          <i class="fas fa-cog"></i> Settings
        </a>
      <?php else: ?>
        <a href="<?= APP_URL ?>/login.php" class="top-brand-header__logout">
          <i class="fas fa-sign-in-alt"></i> Login
        </a>
      <?php endif; ?>
    </div>
    <button type="button" class="mobile-nav-toggle" id="mobileNavToggle" aria-label="Open navigation menu" aria-expanded="false" aria-controls="mobileNavDrawer">
      <i class="fas fa-bars"></i>
    </button>
  </header>

  <!-- ── Mobile Slide-Out Navigation Sidebar ──────────────────── -->
  <div class="mobile-nav-backdrop" id="mobileNavBackdrop"></div>
  <aside class="mobile-nav-drawer" id="mobileNavDrawer" aria-hidden="true">
    <div class="mobile-nav-drawer__head">
      <div class="mobile-nav-drawer__brand">
        <img src="<?= APP_URL ?>/assets/images/brand-logo.png?v=<?= filemtime(__DIR__ . '/../assets/images/brand-logo.png') ?>" alt="Calibration Management System Logo">
        <span>Menu</span>
      </div>
      <button type="button" class="mobile-nav-drawer__close" id="mobileNavClose" aria-label="Close navigation menu">&times;</button>
    </div>
    <nav class="mobile-nav-drawer__links">
      <a href="<?= APP_URL ?>/verify.php" class="mobile-nav-drawer__link <?= ($activePage === 'verify') ? 'active' : '' ?>">
        <i class="fas fa-qrcode"></i> Verify Certificate
      </a>
      <?php if (isFullyAuthenticated()): ?>
        <?php if (($_SESSION['user']['role'] ?? '') === 'admin'): ?>
          <a href="<?= APP_URL ?>/admin.php" class="mobile-nav-drawer__link <?= ($activePage === 'admin') ? 'active' : '' ?>" style="color: #fef08a !important;">
            <i class="fas fa-shield-alt"></i> Admin Panel
          </a>
          <a href="<?= APP_URL ?>/admin_companies.php" class="mobile-nav-drawer__link <?= ($activePage === 'admin_companies') ? 'active' : '' ?>" style="color: #fef08a !important;">
            <i class="fas fa-building"></i> Companies
          </a>
        <?php endif; ?>
        <a href="<?= APP_URL ?>/master_instruments_manager.php" class="mobile-nav-drawer__link <?= ($activePage === 'master_instruments') ? 'active' : '' ?>">
          <i class="fas fa-tools"></i> Master Instruments
        </a>
        <a href="<?= APP_URL ?>/dashboard.php" class="mobile-nav-drawer__link <?= ($activePage === 'dashboard') ? 'active' : '' ?>">
          <i class="fas fa-chart-line"></i> Dashboard
        </a>
        <a href="<?= APP_URL ?>/settings.php" class="mobile-nav-drawer__link <?= ($activePage === 'settings') ? 'active' : '' ?>">
          <i class="fas fa-cog"></i> Settings
        </a>
      <?php else: ?>
        <a href="<?= APP_URL ?>/login.php" class="mobile-nav-drawer__link mobile-nav-drawer__link--logout <?= ($activePage === 'login') ? 'active' : '' ?>">
          <i class="fas fa-sign-in-alt"></i> Login
        </a>
      <?php endif; ?>
    </nav>
  </aside>
  <script>
    (function() {
      const toggle = document.getElementById('mobileNavToggle');
      const drawer = document.getElementById('mobileNavDrawer');
      const backdrop = document.getElementById('mobileNavBackdrop');
      const closeBtn = document.getElementById('mobileNavClose');
      if (!toggle || !drawer || !backdrop) return;

      function setOpen(isOpen) {
        drawer.classList.toggle('open', isOpen);
        backdrop.classList.toggle('open', isOpen);
        drawer.setAttribute('aria-hidden', isOpen ? 'false' : 'true');
        toggle.setAttribute('aria-expanded', isOpen ? 'true' : 'false');
      }

      toggle.addEventListener('click', () => setOpen(!drawer.classList.contains('open')));
      backdrop.addEventListener('click', () => setOpen(false));
      if (closeBtn) closeBtn.addEventListener('click', () => setOpen(false));
      drawer.querySelectorAll('a').forEach(link => link.addEventListener('click', () => setOpen(false)));
      document.addEventListener('keydown', (e) => {
        if (e.key === 'Escape' && drawer.classList.contains('open')) setOpen(false);
      });
    })();
  </script>
<?php endif; ?>

<?php if (isFullyAuthenticated() && !empty($expiringMasters) && strpos($_SERVER['PHP_SELF'] ?? '', 'master_instruments_manager.php') === false): ?>
  <!-- ── Master Instruments Recalibration Alert Modal ── -->
  <div id="masterRecalibModal" class="modal-overlay" style="display: none; position: fixed; top: 0; left: 0; width: 100vw; height: 100vh; background: rgba(0, 0, 0, 0.65); z-index: 100000; align-items: center; justify-content: center; backdrop-filter: blur(4px);">
    <div style="background: #ffffff; width: 90%; max-width: 540px; border-radius: 16px; box-shadow: 0 20px 50px rgba(0,0,0,0.3); border: 2px solid #ef4444; overflow: hidden; animation: popIn 0.3s cubic-bezier(0.175, 0.885, 0.32, 1.275);">
      <div style="background: linear-gradient(135deg, #dc2626 0%, #991b1b 100%); color: white; padding: 20px 24px; position: relative; display: flex; align-items: center; gap: 14px;">
        <div style="font-size: 2rem;">🚨</div>
        <div>
          <h3 style="margin: 0; font-size: 1.05rem; font-weight: 800; text-transform: uppercase; letter-spacing: 0.5px; color: white;">RECALIBRATE REQUIRE FOR ALL MASTER INSTRUMENTS</h3>
          <p style="margin: 4px 0 0 0; font-size: 0.82rem; opacity: 0.9;">Annual calibration expiry notice for master equipment</p>
        </div>
        <button onclick="dismissMasterRecalibModal(false)" style="position: absolute; top: 16px; right: 16px; background: rgba(255,255,255,0.2); border: none; color: white; width: 30px; height: 30px; border-radius: 50%; cursor: pointer; font-size: 16px; display: flex; align-items: center; justify-content: center;">✕</button>
      </div>
      <div style="padding: 24px;">
        <p style="margin: 0 0 14px 0; font-size: 0.92rem; color: #334155; line-height: 1.5; font-weight: 600;">
          Attention: One or more master instruments are expired or due for annual recalibration:
        </p>
        <ul style="margin: 0 0 20px 0; padding-left: 20px; color: #991b1b; font-size: 0.88rem; font-weight: 600; display: flex; flex-direction: column; gap: 6px;">
          <?php foreach ($expiringMasters as $exp): ?>
            <li>
              <strong><?= htmlspecialchars($exp['name']) ?></strong> 
              (Due: <?= htmlspecialchars($exp['due_date']) ?> — 
              <span style="color: <?= $exp['is_expired'] ? '#dc2626' : '#d97706' ?>;">
                <?= $exp['is_expired'] ? 'EXPIRED' : $exp['days_left'] . ' days remaining' ?>
              </span>)
            </li>
          <?php endforeach; ?>
        </ul>

        <div style="display: flex; flex-direction: column; gap: 10px;">
          <a href="<?= APP_URL ?>/master_instruments_manager.php" style="display: block; text-align: center; background: #00796b; color: white; font-weight: 700; padding: 12px 20px; border-radius: 8px; text-decoration: none; font-size: 0.92rem; box-shadow: 0 4px 12px rgba(0,121,107,0.3); transition: all 0.2s;">
            🛠️ UPDATE MASTER INSTRUMENT CALIBRATION DETAILS
          </a>
          <button onclick="dismissMasterRecalibModal(true)" style="background: #f1f5f9; color: #475569; font-weight: 600; padding: 10px 20px; border: 1px solid #cbd5e1; border-radius: 8px; font-size: 0.88rem; cursor: pointer; transition: all 0.2s;">
            ⏰ REMIND ME LATER
          </button>
        </div>
      </div>
    </div>
  </div>
  <script>
    document.addEventListener('DOMContentLoaded', function() {
      if (!sessionStorage.getItem('master_recalib_remind_later')) {
        const modal = document.getElementById('masterRecalibModal');
        if (modal) modal.style.display = 'flex';
      }
    });
    function dismissMasterRecalibModal(isRemindLater) {
      if (isRemindLater) {
        sessionStorage.setItem('master_recalib_remind_later', 'true');
      }
      const modal = document.getElementById('masterRecalibModal');
      if (modal) modal.style.display = 'none';
    }
  </script>
<?php endif; ?>