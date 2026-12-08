<?php
require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/schema.php';
requireLogin();

$pageTitle  = 'CBR Mould Calibration';
$activePage = 'certificate';
include __DIR__ . '/../includes/header.php';

$db = getDB();
ensureInstrumentTypesSeeded($db);
$stmt = $db->prepare("SELECT * FROM instrument_types WHERE slug = 'cbr_mould' LIMIT 1");
$stmt->execute();
$instrument = $stmt->fetch();
$instrumentId = $instrument['id'] ?? null;
?>

<?php include __DIR__ . '/../includes/certificate_dock.php'; ?>
<div class="container">
    <h2 class="centered">CBR MOULD CALIBRATION CERTIFICATE</h2>
    <form id="calibrationForm">
      <div class="title_input_pair">
        <label for="certificateNumber">Certificate No:</label>
        <input type="text" id="certificateNumber" required oninput="updateCbrIdRange()">
      </div>
      <div class="date">
        <div class="title_input_pair">
          <label for="calibrationDate">Date of Calibration:</label>
          <input type="date" id="calibrationDate" onchange="calculateNextDate()" required>
        </div>
        <div class="title_input_pair">
          <label for="nextCalibrationDate">Next Suggested Date:</label>
          <input type="date" id="nextCalibrationDate" required>
        </div>
      </div>
      <div class="title_input_pair">
        <label for="partyName">Company Name:</label>
        <input type="text" id="partyName" required>
      </div>
      <div class="title_input_pair">
        <label for="siteLocation">Site Location:</label>
        <input type="text" id="siteLocation" required>
      </div>
      <div class="title_input_pair">
        <label for="quantity">NO. OF CBR MOULDS:</label>
        <input type="number" id="quantity" name="quantity" value="3" min="1" max="100" required oninput="handleCbrQuantityChange()" onchange="handleCbrQuantityChange()">
      </div>
      <div class="title_input_pair">
        <label for="idNoRange">ID NO / SERIAL RANGE:</label>
        <input type="text" id="idNoRange" placeholder="Auto-generated when Quantity > 1" oninput="this.dataset.userEdited = this.value.trim() ? 'true' : ''">
      </div>
      <input type="hidden" id="size" name="size" value="175 MM × 150 MM">

      <!-- Mould Dimensions Section -->
      <div style="margin-top: 20px; background: #f8fafc; padding: 15px; border-radius: 8px; border: 1px solid #e2e8f0;">
        <div style="display: flex; align-items: center; justify-content: space-between; margin-bottom: 12px; flex-wrap: wrap; gap: 8px;">
          <div>
            <h4 style="margin:0; color: #1e293b;">CBR Mould Dimensions (Prefilled Standard: Height 175 MM × Round 150 MM):</h4>
            <span style="font-size: 11px; color: #64748b; font-weight: 500;">Rows match quantity automatically; customize individual mould measurements below if needed.</span>
          </div>
          <button type="button" onclick="resetCbrRowDefaults()" style="background: #00796b; color: white; border: none; padding: 6px 12px; border-radius: 6px; cursor: pointer; font-size: 12px; font-weight: 600;">
            ✨ Prefill 175 MM × 150 MM
          </button>
        </div>
        <div id="cbrRowsContainer" style="display: flex; flex-direction: column; gap: 8px;">
          <!-- Dynamic rows injected by renderCbrRows() -->
        </div>
      </div>

      <?php include __DIR__ . '/../includes/certificate_loader.php'; ?>
    </form>
  </div>

<script src="<?= APP_URL ?>/assets/js/general-v3.js?v=<?= filemtime(__DIR__ . '/../assets/js/general-v3.js') ?>"></script>
  <script>
    const INSTRUMENT_ID = <?= json_encode($instrumentId) ?>;
    window.INSTRUMENT_SLUG = 'cbr_mould';

    function incrementCertificateNumber(baseCertNo, increment) {
      if (!baseCertNo || increment === 0) return baseCertNo;
      let val = baseCertNo;
      for (let i = 0; i < increment; i++) {
        const match = val.match(/^(.*?)(\d+)$/);
        if (match) {
          const prefix = match[1];
          const numStr = match[2];
          const nextNum = parseInt(numStr, 10) + 1;
          const paddedNum = String(nextNum).padStart(numStr.length, '0');
          val = prefix + paddedNum;
        } else {
          break;
        }
      }
      return val;
    }

    function updateCbrIdRange() {
      const idInput = document.getElementById('idNoRange');
      const certInput = document.getElementById('certificateNumber');
      const qtyInput = document.getElementById('quantity');
      if (!idInput || !certInput || idInput.dataset.userEdited === 'true') return;

      const baseCert = certInput.value.trim();
      const qty = Math.max(1, parseInt(qtyInput ? qtyInput.value : '1', 10) || 1);
      if (!baseCert) {
        idInput.value = '';
        return;
      }
      if (qty > 1) {
        const lastCert = incrementCertificateNumber(baseCert, qty - 1);
        idInput.value = `${baseCert} to ${lastCert}`;
      } else {
        idInput.value = baseCert;
      }
    }

    function renderCbrRows(preservedData) {
      const qtyInput = document.getElementById('quantity');
      const container = document.getElementById('cbrRowsContainer');
      if (!qtyInput || !container) return;

      const qty = Math.min(100, Math.max(1, parseInt(qtyInput.value, 10) || 1));
      const existingValues = preservedData || {};
      if (!preservedData) {
        container.querySelectorAll('input').forEach(inp => {
          if (inp.id) existingValues[inp.id] = inp.value;
        });
      }

      container.innerHTML = '';
      for (let i = 1; i <= qty; i++) {
        const hVal = existingValues[`cbr_height_${i}`] !== undefined ? existingValues[`cbr_height_${i}`] : '175 MM';
        const rVal = existingValues[`cbr_round_${i}`] !== undefined ? existingValues[`cbr_round_${i}`] : '150 MM';

        const row = document.createElement('div');
        row.style.cssText = 'display: grid; grid-template-columns: 70px 1fr 1fr; gap: 8px; align-items: center; background: #ffffff; padding: 8px 10px; border-radius: 6px; border: 1px solid #e2e8f0;';
        row.innerHTML = `
          <span style="font-weight: 700; font-size: 13px; color: #00796b;">#${String(i).padStart(2, '0')}</span>
          <input type="text" id="cbr_height_${i}" value="${String(hVal).replace(/"/g, '&quot;')}" placeholder="Height (175 MM)" aria-label="Mould ${i} Height" required style="padding: 6px 8px; border: 1px solid #cbd5e1; border-radius: 4px; font-size: 13px;">
          <input type="text" id="cbr_round_${i}" value="${String(rVal).replace(/"/g, '&quot;')}" placeholder="Round (150 MM)" aria-label="Mould ${i} Round" required style="padding: 6px 8px; border: 1px solid #cbd5e1; border-radius: 4px; font-size: 13px;">
        `;
        container.appendChild(row);
      }

      const sizeHidden = document.getElementById('size');
      const h1 = document.getElementById('cbr_height_1');
      const r1 = document.getElementById('cbr_round_1');
      if (sizeHidden) {
        sizeHidden.value = `${h1 ? h1.value : '175 MM'} × ${r1 ? r1.value : '150 MM'}`;
      }
    }

    function handleCbrQuantityChange() {
      renderCbrRows();
      updateCbrIdRange();
    }

    function resetCbrRowDefaults() {
      const container = document.getElementById('cbrRowsContainer');
      if (!container) return;
      const qty = Math.min(100, Math.max(1, parseInt(document.getElementById('quantity')?.value || '3', 10) || 3));
      for (let i = 1; i <= qty; i++) {
        const hEl = document.getElementById(`cbr_height_${i}`);
        const rEl = document.getElementById(`cbr_round_${i}`);
        if (hEl) hEl.value = '175 MM';
        if (rEl) rEl.value = '150 MM';
      }
      const sizeHidden = document.getElementById('size');
      if (sizeHidden) sizeHidden.value = '175 MM × 150 MM';
      const form = document.getElementById('calibrationForm');
      if (form) form.dispatchEvent(new Event('input', { bubbles: true }));
    }

    window.restoreDynamicFormFields = function(formData) {
      if (!formData) return;
      renderCbrRows(formData);
      if (formData.idNoRange) {
        const idInput = document.getElementById('idNoRange');
        if (idInput) {
          idInput.value = formData.idNoRange;
          idInput.dataset.userEdited = 'true';
        }
      } else {
        updateCbrIdRange();
      }
    };

    document.addEventListener('DOMContentLoaded', function() {
      renderCbrRows();
      const certInput = document.getElementById('certificateNumber');
      if (certInput) {
        const syncIdRange = () => updateCbrIdRange();
        certInput.addEventListener('input', syncIdRange);
        certInput.addEventListener('change', syncIdRange);
      }
      // Refresh ID range once auto-fetched certificate number arrives in prefillForm()
      setTimeout(updateCbrIdRange, 400);
      setTimeout(updateCbrIdRange, 1000);
    });

    window.stickerPdfBlob = null;

    window.getFormDetails = function() {
      const getVal = (id) => {
        const el = document.getElementById(id);
        return el ? el.value.trim() : '';
      };
      const certNo = getVal('certificateNumber');
      const qty = Math.min(100, Math.max(1, parseInt(getVal('quantity') || '3', 10) || 3));
      let idNoRange = getVal('idNoRange');
      if (!idNoRange && certNo) {
        idNoRange = qty > 1 ? `${certNo} to ${incrementCertificateNumber(certNo, qty - 1)}` : certNo;
      }

      const rows = [];
      for (let i = 1; i <= qty; i++) {
        rows.push({
          sr: String(i).padStart(2, '0'),
          height: getVal(`cbr_height_${i}`) || '175 MM',
          round: getVal(`cbr_round_${i}`) || '150 MM'
        });
      }

      return {
        certificateNumber: certNo,
        idNoRange: idNoRange,
        serialNo: idNoRange || certNo,
        calibrationDate: getVal('calibrationDate').split('-').reverse().join('/'),
        nextCalibrationDate: getVal('nextCalibrationDate').split('-').reverse().join('/'),
        partyName: getVal('partyName'),
        siteLocation: getVal('siteLocation'),
        quantity: String(qty),
        size: rows[0] ? `${rows[0].height} × ${rows[0].round}` : '175 MM × 150 MM',
        rows: rows,
        saveentry: `CBRMould_${getVal('partyName')}_${certNo}`
      };
    };

    window.addCertificateDetails = function(doc, details) {
      details = details || {};
      doc.setTextColor(0, 0, 0);
      doc.setDrawColor(0, 0, 0);

      const rows = Array.isArray(details.rows) && details.rows.length
        ? details.rows
        : [{ sr: '01', height: '175 MM', round: '150 MM' }];

      const rowsPerPage = 8;
      const pageCount = Math.ceil(rows.length / rowsPerPage);
      const pageWidth = doc.internal.pageSize.getWidth();
      const master = (typeof getMasterDetails === 'function') ? getMasterDetails('vernier_caliper') : {};

      for (let page = 0; page < pageCount; page++) {
        if (page > 0) doc.addPage();
        const pageRows = rows.slice(page * rowsPerPage, page * rowsPerPage + rowsPerPage)
          .map(r => [r.sr, r.height, r.round]);
        const pageCertNo = incrementCertificateNumber(details.certificateNumber || '', page);

        let Yalign = 45;
        doc.setFont('helvetica', 'bold');
        doc.setFontSize(18);
        doc.text('TEST REPORT', pageWidth / 2, Yalign, { align: 'center' });

        doc.setFontSize(10);
        doc.text(`SR NO: ${pageCertNo}`, 152, Yalign);

        Yalign += 8;
        doc.setFontSize(10.5);
        doc.text(`DATE : ${details.calibrationDate || ''}`, 14, Yalign);

        const labelX = 14;
        const colonX = 64;
        const valX = 68;
        const maxValWidth = 196 - valX;

        function drawField(label, value, gap = 6.5) {
          Yalign += gap;
          doc.setFont('helvetica', 'bold');
          doc.setFontSize(10);
          doc.text(label, labelX, Yalign);
          doc.text(':', colonX, Yalign);
          const lines = doc.splitTextToSize(String(value || ''), maxValWidth);
          doc.text(lines[0] || '', valX, Yalign);
          for (let i = 1; i < lines.length; i++) {
            Yalign += 4.5;
            doc.text(lines[i], valX, Yalign);
          }
        }

        drawField('ISSUED TO', details.partyName || '', 7);
        drawField('LOCATION', details.siteLocation || '', 6.5);
        drawField('NAME OF INSTRUMENTS', 'C B R MOULD', 6.5);
        drawField('ID NO', details.idNoRange || pageCertNo, 6.5);

        Yalign += 6.5;
        doc.setFont('helvetica', 'bold');
        doc.setFontSize(10);
        doc.text('DATE OF CALIBRATION', labelX, Yalign);
        doc.text(':', colonX, Yalign);
        doc.text(details.calibrationDate || '', valX, Yalign);
        doc.text(`DUE DATE : ${details.nextCalibrationDate || ''}`, 145, Yalign);

        Yalign += 5;
        doc.autoTable({
          head: [['SR NO', 'HEIGHT', 'ROUND']],
          body: pageRows,
          startY: Yalign,
          margin: { left: 14, right: 14 },
          theme: 'grid',
          styles: {
            fontSize: 9.5,
            cellPadding: 1.5,
            lineColor: [0, 0, 0],
            textColor: [0, 0, 0],
            lineWidth: 0.25,
            halign: 'center',
            valign: 'middle'
          },
          headStyles: {
            fontSize: 9.5,
            fontStyle: 'bold',
            fillColor: [255, 255, 255],
            textColor: [0, 0, 0],
            lineColor: [0, 0, 0],
            lineWidth: 0.25,
            halign: 'center',
            valign: 'middle'
          },
          columnStyles: {
            0: { cellWidth: 42 },
            1: { cellWidth: 70 },
            2: { cellWidth: 70 }
          }
        });

        let curY = (doc.lastAutoTable ? doc.lastAutoTable.finalY : (Yalign + 32)) + 5;
        doc.setFont('helvetica', 'bold');
        doc.setFontSize(8.5);
        doc.text('REMARKS:-', 14, curY);

        doc.setFont('helvetica', 'normal');
        doc.setFontSize(7.8);
        const remarks = [
          '* These results are obtained at the time of calibration.',
          '* Any hand written correction (except @ or photocopies of the report) invalidates this certificate.',
          '* Environment condition during calibration: 20 ± 2 °C, 40 to 60% RH.',
          '* The uncertainties are for a confidence probability of not less than 95%.',
          '* Reference calibration method no: NCQC/CM/102.',
          '* Reference standard No: IS 2720 (Part 16) / IS 9669.',
          '* Our masters are directly calibrated through Vernier caliper.'
        ];
        remarks.forEach(line => {
          curY += 3.6;
          doc.text(line, 14, curY);
        });

        // Dynamic Master Instrument Details Box (matching IMG_3964)
        curY += 3.5;
        const masterLabelBlock = 'Name\nSerial no:\nRange :\nLeast Count\nValid Up to';
        const masterValueBlock = [
          master.name || 'DIGITAL VERNIER CALIPER',
          master.serial_no || 'Accu Plus / 13-200 (DC-01)',
          master.range_capacity || '0-200 mm',
          master.least_count || '0.01 mm',
          master.due_date || ''
        ].join('\n');
        const traceabilityText = master.traceability ||
          `Traceable to National Standards through ${master.calibrated_by || 'ACLPL, AHMEDABAD'} (Cert No: ${master.cert_no || 'N/A'})`;

        doc.autoTable({
          body: [
            [
              { content: 'Details of master Instrument Used for calibration', styles: { fontStyle: 'bold', valign: 'middle' } },
              { content: masterLabelBlock, styles: { fontStyle: 'bold', valign: 'middle' } },
              { content: masterValueBlock, styles: { valign: 'middle' } }
            ],
            [
              { content: `Cert No: ${master.cert_no || 'N/A'}`, styles: { fontStyle: 'bold', valign: 'middle' } },
              { content: 'Certificate no & Traceability', styles: { fontStyle: 'bold', valign: 'middle' } },
              { content: traceabilityText, styles: { valign: 'middle' } }
            ]
          ],
          startY: curY,
          margin: { left: 14, right: 14 },
          theme: 'grid',
          styles: {
            fontSize: 7.4,
            cellPadding: 1.4,
            lineColor: [0, 0, 0],
            textColor: [0, 0, 0],
            lineWidth: 0.25,
            halign: 'left',
            valign: 'middle'
          },
          columnStyles: {
            0: { cellWidth: 44 },
            1: { cellWidth: 34 },
            2: { cellWidth: 104 }
          }
        });

        const boxEndY = doc.lastAutoTable ? doc.lastAutoTable.finalY : (curY + 26);
        const testedY = Math.min(Math.max(boxEndY + 7, 212), 238);
        const testedX = testedY >= 234 ? 32 : 14;
        doc.setFont('helvetica', 'bold');
        doc.setFontSize(9.5);
        doc.text('Tested by : YOGESH B JOSHI', testedX, testedY);

        doc.setFontSize(10.5);
        doc.text('FOR, ' + (window.PDF_COMPANY_NAME || 'SHREEJI INSTRUMENTS'), 148, 232);
        doc.text('PROPRIETOR', 168, 254);
      }
    };

    async function generateInfoSticker() {
      const { jsPDF } = window.jspdf;
      const width = 60 * 2.83465;
      const height = 30 * 2.83465;
      const doc = new jsPDF({
        orientation: 'landscape',
        unit: 'pt',
        format: [width, height]
      });
      const details = (typeof safeGetFormDetails === 'function') ? safeGetFormDetails() : getFormDetails();
      const primaryBlue = [19, 52, 165];
      const accentRed = [228, 34, 21];
      doc.setDrawColor(...primaryBlue);
      doc.setLineWidth(3);
      doc.rect(0, 0, width, height);

      const logoImg = new Image();
      logoImg.src = '../assets/images/logo.png';
      await new Promise(resolve => { logoImg.onload = resolve; logoImg.onerror = resolve; });
      if (logoImg.width) {
        doc.addImage(logoImg, 'PNG', 8, 4, 12, 16);
      }

      doc.setFont('times', 'bold');
      doc.setFontSize(13);
      doc.setTextColor(...accentRed);
      doc.text(window.PDF_COMPANY_NAME || 'SHREEJI INSTRUMENTS', 30, 13);

      doc.setFont('times', 'normal');
      doc.setFontSize(6);
      doc.setTextColor(...primaryBlue);
      doc.text('SALES • SERVICE • REPAIRING • CALIBRATIONS', 30, 20, { align: 'left' });

      const tableLeft = 15;
      const tableTop = 24;
      const tableWidth = width - 30;
      const rowHeight = 13;
      const labelWidth = tableWidth * 0.4;
      const tableData = [
        { label: 'ID NO.', value: details.idNoRange || details.certificateNumber || 'N/A' },
        { label: 'MODEL', value: `CBR MOULD (Qty: ${details.quantity || '1'})` },
        { label: 'CALIB. DATE', value: details.calibrationDate || 'N/A' },
        { label: 'NEXT DATE', value: details.nextCalibrationDate || 'N/A' }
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
        const rowCenterY = rowY + rowHeight / 2 + 1;
        doc.setFont('times', 'bold');
        doc.setFontSize(4.5);
        doc.setTextColor(...primaryBlue);
        doc.text(row.label, tableLeft + 4, rowCenterY, { baseline: 'middle' });
        doc.setFont('times', 'normal');
        doc.setFontSize(4.5);
        doc.setTextColor(0, 0, 0);
        doc.text(String(row.value), tableLeft + labelWidth + 5, rowCenterY, { baseline: 'middle' });
      });

      window.stickerPdfBlob = doc.output('blob');
      const pdfURL = URL.createObjectURL(window.stickerPdfBlob);
      const frame = document.getElementById('stickerPreviewFrame');
      if (frame) {
        frame.src = pdfURL;
        frame.style.display = 'block';
        frame.scrollIntoView({ behavior: 'smooth' });
      }
      const dockDownloadBtn = document.querySelector('.side-dock #downloadStickerBtn');
      if (dockDownloadBtn) dockDownloadBtn.style.display = 'block';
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
