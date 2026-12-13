<?php
require_once __DIR__ . '/../includes/config.php';
requireLogin();

$pageTitle  = 'ISI Cube Mould Calibration';
$activePage = 'certificate';
include __DIR__ . '/../includes/header.php';

$db = getDB();
$stmt = $db->prepare("SELECT * FROM instrument_types WHERE slug = 'isi_cube' LIMIT 1");
$stmt->execute();
$instrument = $stmt->fetch();
$instrumentId = $instrument['id'] ?? null;
?>

<?php include __DIR__ . '/../includes/certificate_dock.php'; ?>
<div class="container">
    <h2 class="centered">ISI CUBE MOULD CALIBRATION CERTIFICATE</h2>
    <form id="calibrationForm">
      <div class="title_input_pair">
        <label for="certificateNumber">Certificate No:</label>
        <input type="text" id="certificateNumber" name="certificateNumber" required>
      </div>
      <div class="date">
        <div class="title_input_pair">
          <label for="calibrationDate">Date of Calibration:</label>
          <input type="date" id="calibrationDate" name="calibrationDate" onchange="calculateNextDate()" required>
        </div>
        <div class="title_input_pair">
          <label for="nextCalibrationDate">Next Suggested Date:</label>
          <input type="date" id="nextCalibrationDate" name="nextCalibrationDate" required>
        </div>
      </div>
      <div class="title_input_pair">
        <label for="partyName">Company Name:</label>
        <input type="text" id="partyName" name="partyName" required>
      </div>
       <div class="title_input_pair">
        <label for="siteLocation">Site Location:</label>
        <input type="text" id="siteLocation" name="siteLocation" required>
      </div>
      <div class="title_input_pair">
        <label for="size">SIZE:</label>
        <select id="size" name="size" required>
          <option value="">Select Size</option>
          <option value="150MM x 150MM x 150MM">150MM x 150MM x 150MM</option>
          <option value="50MM x 50MM x 50MM">50MM x 50MM x 50MM</option>
          <option value="100MM x 100MM x 100MM">100MM x 100MM x 100MM</option>
          <option value="70.6MM x 70.6MM x 70.6MM">70.6MM x 70.6MM x 70.6MM</option>
          <option value="700MM x 100MM x  100MM ">BIM MOULD</option>
        </select>
      </div>
      <div class="title_input_pair">
        <label for="quantity">NO. OF CUBE:</label>
        <input type="number" id="quantity" name="quantity" required min="1" oninput="generateSerialInputs()" onchange="generateSerialInputs()">
      </div>
      <div class="title_input_pair" style="margin-top: 10px;">
        <div style="display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 10px; background: #f8fcfb; padding: 12px 14px; border-radius: 8px; border: 1.5px solid var(--border);">
          <div>
            <label for="btnToggleHasSerial" style="margin: 0; display: block; font-weight: 700; font-size: 12.5px; color: var(--primary-dk);">IS THERE SERIAL NO.?</label>
            <span id="serialModeHint" style="font-size: 11.5px; color: var(--text-lt); font-weight: 500;">
              Yes — enter each cube's serial number manually
            </span>
          </div>
          <div class="readings-toggle-controls">
            <input type="checkbox" id="hasSerialNumbers" name="hasSerialNumbers" checked hidden>
            <button type="button" id="btnToggleHasSerial" class="readings-toggle-btn is-active" aria-pressed="true">
              <span class="readings-toggle-track"><span class="readings-toggle-thumb"></span></span>
              <span id="serialToggleLabel">Yes (Manual Serial No.)</span>
            </button>
          </div>
        </div>
        <div id="autoSerialPreview" style="display: none; margin-top: 8px; padding: 8px 12px; background: #e0f2f1; border: 1px solid #b2dfdb; border-radius: 6px; font-size: 12px; color: #004d40; font-weight: 600;"></div>
      </div>
      <div id="serialInputs" style="margin-top: 10px; margin-bottom: 15px;"></div>
      <?php include __DIR__ . '/../includes/certificate_loader.php'; ?>
      
  <script src="<?= APP_URL ?>/assets/js/general-v3.js?v=3.6.0&t=<?= time() ?>"></script>
<script>
    window.INSTRUMENT_SLUG = 'isi_cube';

    // IMAGE PRELOADING LOGIC
    let headerImgB64, footerImgB64, stampImgB64, signImgB64;
    window.prepareImages = async function() {
      if (!headerImgB64) headerImgB64 = await loadImageToBase64(SHREEJI_CONFIG.appUrl + "/header.jpeg");
      if (!footerImgB64) footerImgB64 = await loadImageToBase64(SHREEJI_CONFIG.appUrl + "/footer.jpeg");
      if (!stampImgB64)  stampImgB64  = await loadImageToBase64(SHREEJI_CONFIG.appUrl + "/stamp.jpeg");
      if (!signImgB64)   signImgB64   = await loadImageToBase64(SHREEJI_CONFIG.appUrl + "/sign.jpeg");
    }
    function loadImageToBase64(url) {
      return new Promise((resolve, reject) => {
        var img = new window.Image();
        img.crossOrigin = "Anonymous";
        img.onload = function () {
          var canvas = document.createElement("canvas");
          canvas.width = img.width;
          canvas.height = img.height;
          var ctx = canvas.getContext("2d");
          ctx.drawImage(img, 0, 0);
          resolve(canvas.toDataURL("image/png"));
        };
        img.onerror = reject;
        img.src = url;
      });
    }

    function formatIsiAutoSerial(index) {
      return 'ISI-' + String(index).padStart(3, '0');
    }

    function isManualSerialEnabled() {
      const cb = document.getElementById('hasSerialNumbers');
      return cb ? cb.checked : true;
    }

    window.syncSerialModeUI = function() {
      const hasSerial = isManualSerialEnabled();
      const btn       = document.getElementById('btnToggleHasSerial');
      const labelEl   = document.getElementById('serialToggleLabel');
      const hintEl    = document.getElementById('serialModeHint');
      const previewEl = document.getElementById('autoSerialPreview');
      const container = document.getElementById('serialInputs');
      const qty       = parseInt((document.getElementById('quantity') || {}).value, 10);

      if (btn) {
        btn.classList.toggle('is-active', hasSerial);
        btn.setAttribute('aria-pressed', hasSerial ? 'true' : 'false');
      }
      if (labelEl) {
        labelEl.textContent = hasSerial ? 'Yes (Manual Serial No.)' : 'No (Auto ISI-001...)';
      }
      if (hintEl) {
        hintEl.textContent = hasSerial
          ? "Yes — enter each cube's serial number manually"
          : 'No — auto-generate ISI-001 to ISI-N sequence';
      }
      if (container) {
        container.style.display = hasSerial ? 'block' : 'none';
        container.querySelectorAll('input').forEach(inp => {
          inp.disabled = !hasSerial;
          inp.required = hasSerial;
        });
      }
      if (previewEl) {
        if (hasSerial) {
          previewEl.style.display = 'none';
          previewEl.textContent = '';
        } else {
          previewEl.style.display = 'block';
          if (!isNaN(qty) && qty > 0) {
            const first = formatIsiAutoSerial(1);
            const last  = formatIsiAutoSerial(qty);
            previewEl.textContent = qty === 1
              ? `Auto-generated Serial No.: ${first}`
              : `Auto-generated Serial No.: ${first} to ${last} (${qty} cubes)`;
          } else {
            previewEl.textContent = 'Auto-generated Serial No.: ISI-001, ISI-002, ... (enter No. of Cube above)';
          }
        }
      }
    };

    function getFormDetails() {
      const getVal = (id) => {
        const el = document.getElementById(id);
        return el ? el.value : "";
      };
      const formatDate = (val) => {
        return val ? val.split("-").reverse().join("/") : "";
      };
      const certNo = getVal("certificateNumber");
      const partyName = getVal("partyName");
      const qtyStr = getVal("quantity");
      const qty = parseInt(qtyStr) || 0;
      const hasSerial = isManualSerialEnabled();
      let serials = [];
      let detailsObj = {
        certificateNumber: certNo,
        calibrationDate: formatDate(getVal("calibrationDate")),
        siteLocation: getVal("siteLocation"),
        partyName: partyName,
        quantity: qtyStr,
        size: getVal("size"),
        hasSerialNumbers: hasSerial,
        nextCalibrationDate: formatDate(getVal("nextCalibrationDate")),
        saveentry: `ISICube_${partyName}_${certNo}`
      };

      for (let i = 1; i <= qty; i++) {
        const val = hasSerial ? getVal(`serial${i}`) : formatIsiAutoSerial(i);
        serials.push(val);
        detailsObj[`serial${i}`] = val;
      }
      detailsObj.serials = serials;

      return detailsObj;
    }
    window.getFormDetails = getFormDetails;

    window.generateSerialInputs = function() {
      const qtyInput = document.getElementById('quantity');
      if (!qtyInput) return;
      const qty = parseInt(qtyInput.value);
      const container = document.getElementById('serialInputs');
      if (!container) return;
      const hasSerial = isManualSerialEnabled();

      if (isNaN(qty) || qty <= 0) {
        container.innerHTML = '';
        window.syncSerialModeUI();
        return;
      }

      if (hasSerial) {
        const currentInputs = container.querySelectorAll('input');
        const currentCount = currentInputs.length;
        if (qty > currentCount) {
          for (let i = currentCount + 1; i <= qty; i++) {
            const div = document.createElement('div');
            div.className = 'title_input_pair';
            div.style.marginBottom = '10px';
            div.innerHTML = `<label for="serial${i}">Cube #${i} Serial No:</label><input type="text" id="serial${i}" name="serial${i}" placeholder="Enter Serial No for Cube ${i}" required>`;
            container.appendChild(div);
          }
        } else if (qty < currentCount) {
          for (let i = currentCount; i > qty; i--) {
            const input = document.getElementById(`serial${i}`);
            if (input && input.parentElement) input.parentElement.remove();
          }
        }
      }

      window.syncSerialModeUI();
    };

    window.restoreDynamicFormFields = function(formData) {
      const cb = document.getElementById('hasSerialNumbers');
      if (cb) {
        if (formData && Object.prototype.hasOwnProperty.call(formData, 'hasSerialNumbers')) {
          cb.checked = Boolean(formData.hasSerialNumbers);
        } else {
          cb.checked = true;
        }
      }
      window.generateSerialInputs();
      if (isManualSerialEnabled() && formData) {
        for (const [key, value] of Object.entries(formData)) {
          if (/^serial\d+$/.test(key)) {
            const inp = document.getElementById(key);
            if (inp) inp.value = value;
          }
        }
      }
    };

    function drawHeader(doc, details) {
      const center = doc.internal.pageSize.getWidth() / 2;
      doc.setFont("helvetica", "bold");
      doc.setFontSize(23);
      doc.text("TEST REPORT FOR ISI CUBE MOULD", center, 50, { align: 'center' });
      doc.text(details.size || '', center, 57, { align: 'center' });

      doc.setFontSize(12);
      doc.text(`DATE:-${details.calibrationDate || ''}`, 155, 66);
      doc.text(`REF NO                        :-     ${details.certificateNumber || ''}`, 14, 66);
      const fields = [
        ['NAME OF PARTY', details.partyName],
        ['EQUIPMENT NAME', `ISI CUBE MOULD (${details.size || ''})`],
        ['NEXT DUE DATE', details.nextCalibrationDate],
      ];
      let y = 74;
      fields.forEach(([label, value]) => {
        const text = value || '';
        doc.setFontSize(12);
        doc.text(label, 14, y);
        doc.text(':-', 60, y);
        let lines = doc.splitTextToSize(text, 126);
        if (lines.length > 2) {
          doc.setFontSize(Math.min(11, 12 * 126 / doc.getTextWidth(text) * 1.8));
          lines = doc.splitTextToSize(text, 126);
          if (lines.length > 2) {
            doc.setFontSize(doc.getFontSize() * 0.5);
            lines = doc.splitTextToSize(text, 126);
          }
        }
        lines.forEach((line, i) => doc.text(line, 68, y + i * 4.5));
        y += 8 + Math.max(0, lines.length - 1) * 4.5;
      });
      doc.setFontSize(12);
      doc.text('SITE LOCATION', 14, y);
      doc.text(':-', 60, y);
      const locationWidth = 126;
      const wrappedLocation = doc.splitTextToSize(details.siteLocation || '', locationWidth);
      const locationLines = wrappedLocation.slice(0, 3);
      if (wrappedLocation.length > 3) {
        let lastLine = locationLines[2].trimEnd();
        while (doc.getTextWidth(lastLine + '…') > locationWidth) {
          lastLine = lastLine.slice(0, -1).trimEnd();
        }
        locationLines[2] = lastLine + '…';
      }
      locationLines.forEach((line, i) => doc.text(line, 68, y + i * 4.5));
      return y + 5 + Math.max(0, locationLines.length - 1) * 4.5;
    }

    window.addCertificateDetails = function(doc, details) {
      details = details || {};
      let qty = parseInt(details.quantity);
      if (isNaN(qty) || qty <= 0) {
        qty = 1;
      }
      let sizeStr = details.size || "";
      let parts = (sizeStr || "").split(/x/i).map(s => s.trim()).filter(Boolean);
      let length = parts[0] || "";
      let height = parts[1] || parts[0] || "";
      let width  = parts[2] || parts[0] || "";
      const headers = [["SR.NO", "SERIAL NO", "LENGTH", "HEIGHT", "WIDTH"]];
      const allRows = [];
      const serials = details.serials || [];
      const hasSerial = details.hasSerialNumbers !== false;
      for (let i = 1; i <= qty; i++) {
        const serialNo = hasSerial
          ? (serials[i - 1] || details[`serial${i}`] || "")
          : (serials[i - 1] || formatIsiAutoSerial(i));
        allRows.push([i, serialNo, length, height, width]);
      }
      const pageCount = Math.ceil(allRows.length / 10);
      doc.certificatePageNumbers = [];
      for (let page = 0; page < pageCount; page++) {
        if (page > 0) doc.addPage();
        let pageRows = allRows.slice(page * 10, page * 10 + 10);
        let refNo = incrementPrintedCertificateNumber(details.certificateNumber || "", page);
        let pageDetails = { ...details, certificateNumber: refNo };
        doc.certificatePageNumbers.push(refNo);
        const tableY = drawHeader(doc, pageDetails);
        doc.autoTable({
          head: headers,
          body: pageRows,
          startY: tableY,
          margin: { left: 14, right: 14, bottom: 70 },
          didParseCell({ section, column, cell }) {
            if (section !== 'body' || column.index !== 1) return;
            doc.setFontSize(cell.styles.fontSize);
            const width = doc.getTextWidth(cell.text.join(' '));
            if (width > 40) cell.styles.fontSize *= 40 / width;
          },
          styles: {
            fontSize: 12,
            cellPadding: 1.5,
            lineColor: [0, 0, 0],
            textColor: [0, 0, 0],
            lineWidth: 0.2,
            halign: 'center',
            valign: 'middle'
          },
          headStyles: {
            fontSize: 14,
            fillColor: [255, 255, 255],
            textColor: [0, 0, 0],
            lineColor: [0, 0, 0],
            lineWidth: 0.2,
            halign: 'center',
            valign: 'middle'
          },
          columnStyles: {
            0: { cellWidth: 20 },
            1: { cellWidth: 45 },
            2: { cellWidth: 39 },
            3: { cellWidth: 39 },
            4: { cellWidth: 39 }
          },
          alternateRowStyles: {
            fillColor: [255, 255, 255]
          }
        });
        const calibratedY = doc.lastAutoTable.finalY + 7;
        doc.setFont("helvetica", "bold");
        doc.setFontSize(10);
        doc.text("CALIBRATED BY: YOGESH B JOSHI", 14, calibratedY);
        doc.setFontSize(9);
        const remarks = [
          "• REMARKS: This certificate is valid for 12 months from the date of calibration.",
          "• This certificate refers to the value obtained at the time of calibration.",
        ];
        let remarksY = calibratedY + 6;
        for (const remark of remarks) {
          const lines = doc.splitTextToSize(remark, 175);
          for (const line of lines) {
            doc.text(line, 14, remarksY);
            remarksY += 4.5;
          }
        }
        doc.setFontSize(10.5);
        doc.text("FOR, " + (window.PDF_COMPANY_NAME || "SHREEJI INSTRUMENTS"), 150, 236);
        doc.text("PROPRIETOR", 170, 254);
      }
    };
    function addCertificateDetails(doc, details) {
      return window.addCertificateDetails(doc, details);
    }

    // Preload images on load & listen to quantity & serial toggle changes
    document.addEventListener("DOMContentLoaded", async function() {
      const qtyInput = document.getElementById('quantity');
      if (qtyInput) {
        qtyInput.addEventListener('input', window.generateSerialInputs);
        qtyInput.addEventListener('change', window.generateSerialInputs);
        qtyInput.addEventListener('keyup', window.generateSerialInputs);
      }

      const toggleBtn = document.getElementById('btnToggleHasSerial');
      const hasSerialCb = document.getElementById('hasSerialNumbers');
      if (toggleBtn && hasSerialCb) {
        toggleBtn.addEventListener('click', function() {
          hasSerialCb.checked = !hasSerialCb.checked;
          hasSerialCb.dispatchEvent(new Event('change', { bubbles: true }));
        });
        hasSerialCb.addEventListener('change', function() {
          window.generateSerialInputs();
        });
      }
      window.syncSerialModeUI();

      await prepareImages();
    });
  
      window.stickerPdfBlob = null;
      async function generateInfoSticker() {
        const { jsPDF } = window.jspdf;
        const width = 60 * 2.83465;
        const height = 30 * 2.83465;
        const doc = new jsPDF({
          orientation: "landscape",
          unit: "pt",
          format: [width, height]
        });
        const details = (typeof safeGetFormDetails === 'function') ? safeGetFormDetails() : getFormDetails();
        const primaryBlue = [19, 52, 165];
        const accentRed = [228, 34, 21];
        doc.setDrawColor(...primaryBlue);
        doc.setLineWidth(3);
        doc.rect(0, 0, width, height);

        const logoImg = new Image();
        logoImg.src = "../assets/images/logo.png";
        await new Promise(resolve => { logoImg.onload = resolve; logoImg.onerror = resolve; });
        if (logoImg.width) {
          doc.addImage(logoImg, "PNG", 8, 4, 12, 16);
        }

        doc.setFont("times", "bold");
        doc.setFontSize(13);
        doc.setTextColor(...accentRed);
        doc.text(window.PDF_COMPANY_NAME, 30, 13);

        doc.setFont("times", "normal");
        doc.setFontSize(6);
        doc.setTextColor(...primaryBlue);
        doc.text("SALES • SERVICE • REPAIRING • CALIBRATIONS", 30, 20, { align: "left" });

        const tableLeft = 15;
        const tableTop = 24;
        const tableWidth = width - 30;
        const rowHeight = 13;
        const labelWidth = tableWidth * 0.4;
        const tableData = [
          { label: "SERIAL NO.", value: details.serialNo || details.certificateNumber || "N/A" },
          { label: "MODEL", value: details.equipmentType || details.modelNo || "N/A" },
          { label: "CALIB. DATE", value: details.calibrationDate || "N/A" },
          { label: "NEXT DATE", value: details.nextCalibrationDate || "N/A" },
        ];

        doc.setDrawColor(0, 0, 0);
        doc.setLineWidth(1);
        doc.rect(tableLeft, tableTop, tableWidth, rowHeight * tableData.length);
        tableData.forEach((row, index) => {
          const rowY = tableTop + (index * rowHeight);
          if (index > 0) doc.line(tableLeft, rowY, tableLeft + tableWidth, rowY);
          doc.line(tableLeft + labelWidth, rowY, tableLeft + labelWidth, rowY + rowHeight);
          doc.setFillColor(255, 255, 255);
          doc.rect(tableLeft, rowY, labelWidth, rowHeight, 'F');
          const labelY = rowY + rowHeight / 2 + 1;
          const valueY = rowY + rowHeight / 2 + 1;
          doc.setFont("times", "bold");
          doc.setFontSize(4.5);
          doc.setTextColor(...primaryBlue);
          doc.text(row.label, tableLeft + 4, labelY, { baseline: 'middle' });
          doc.setFont("times", "normal");
          doc.setFontSize(4.5);
          doc.setTextColor(0, 0, 0);
          doc.text(String(row.value), tableLeft + labelWidth + 5, valueY, { baseline: 'middle' });
        });

        window.stickerPdfBlob = doc.output('blob');
        const pdfURL = URL.createObjectURL(stickerPdfBlob);
        const frame = document.getElementById("stickerPreviewFrame");
        if (frame) {
          frame.src = pdfURL;
          frame.style.display = "block";
          frame.scrollIntoView({ behavior: 'smooth' });
        }
        const dockDownloadBtn = document.querySelector('.side-dock #downloadStickerBtn');
        if (dockDownloadBtn) dockDownloadBtn.style.display = "block";
      }

      async function downloadSticker() {
        if (!window.stickerPdfBlob) {
          alert('Please generate the sticker first!');
          return;
        }
        const details = (typeof safeGetFormDetails === 'function') ? safeGetFormDetails() : getFormDetails();
        const fileName = `${details.saveentry || 'sticker'}_sticker.pdf`;
        await savePDFWithLocation(window.stickerPdfBlob, fileName);
      }

    window.generateInfoSticker = generateInfoSticker;
    window.downloadSticker = downloadSticker;
</script>

<?php include __DIR__ . '/../includes/footer.php'; ?>

