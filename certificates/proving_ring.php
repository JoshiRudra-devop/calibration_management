<?php
require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/schema.php';
requireLogin();

$pageTitle  = 'Proving Ring Calibration';
$activePage = 'certificate';
include __DIR__ . '/../includes/header.php';

$db = getDB();
ensureInstrumentTypesSeeded($db);
$stmt = $db->prepare("SELECT * FROM instrument_types WHERE slug = 'proving_ring' LIMIT 1");
$stmt->execute();
$instrument = $stmt->fetch();
$instrumentId = $instrument['id'] ?? null;
?>

<?php include __DIR__ . '/../includes/certificate_dock.php'; ?>
<div class="container">
    <h2 class="centered">PROVING RING CALIBRATION CERTIFICATE</h2>
    <form id="calibrationForm">
      <div class="title_input_pair">
        <label for="certificateNumber">Certificate No:</label>
        <input type="text" id="certificateNumber" required>
      </div>
      <div class="title_input_pair">
        <label for="serialNo">SR NO (Serial No):</label>
        <div style="display: flex; flex-direction: column; gap: 4px; width: 100%;">
          <input type="text" id="serialNo" required>
          <div style="display: flex; align-items: center; gap: 6px; margin-top: 2px;">
            <input type="checkbox" id="useCertNoAsSerial" style="width: auto; margin: 0; cursor: pointer;" onchange="toggleCertNoAsSerial()" checked>
            <label for="useCertNoAsSerial" style="font-weight: normal; font-size: 12px; cursor: pointer; display: inline; margin: 0; user-select: none;">Use Certificate No. as Serial No.</label>
          </div>
        </div>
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
        <label for="capacity">PROVING RING CAPACITY:</label>
        <select id="capacity" onchange="updateProvingRingTable()" required>
          <option value="10 kN">10 kN (Step: 1.0 kN)</option>
          <option value="25 kN">25 kN (Step: 2.5 kN)</option>
          <option value="30 kN" selected>30 kN (Step: 3.0 kN)</option>
          <option value="50 kN">50 kN (Step: 5.0 kN)</option>
        </select>
      </div>
      <div class="title_input_pair">
        <label for="make">MAKE:</label>
        <input type="text" id="make" value="SHREEJI" placeholder="e.g. SHREEJI / HEICO" required>
      </div>
      <div class="title_input_pair">
        <label for="calibInstrumentUsed">CALIBRATION INSTRUMENTS USED:</label>
        <input type="text" id="calibInstrumentUsed" value="PROVING RING CAP 100KN SR NO 061 UETAS CALIBRATED." required>
      </div>
      <div class="title_input_pair">
        <label for="siteLocation">Site Location:</label>
        <input type="text" id="siteLocation" required>
      </div>

      <!-- Proving Ring Observed Readings Table Section -->
      <div style="margin-top: 20px; background: #f8fafc; padding: 15px; border-radius: 8px; border: 1px solid #e2e8f0;">
        <div style="display: flex; align-items: center; justify-content: space-between; margin-bottom: 12px; flex-wrap: wrap; gap: 8px;">
          <div>
            <h4 style="margin:0; color: #1e293b;">Proving Ring Divisions &amp; Observed Readings:</h4>
            <span id="provingRingSpecHint" style="font-size: 11px; color: #64748b; font-weight: 500;">10-Step Load Increments (10% of Capacity) — Enter Observed Readings (Average of Three Readings)</span>
          </div>
          <button type="button" onclick="generateSampleProvingReadings()" style="background: #1e293b; color: white; border: none; padding: 6px 12px; border-radius: 6px; cursor: pointer; font-size: 12px; font-weight: 600;">
            🎲 Fill Sample Readings
          </button>
        </div>

        <div style="overflow-x: auto;">
          <table style="width: 100%; border-collapse: collapse; background: #ffffff; border: 1px solid #cbd5e1; border-radius: 6px; overflow: hidden;">
            <thead>
              <tr style="background: #00796b; color: #ffffff; font-size: 12px; text-transform: uppercase;">
                <th style="padding: 8px; border: 1px solid #00695c; width: 65px;">SR. NO</th>
                <th style="padding: 8px; border: 1px solid #00695c;">Standard Proving Reading Divn (kN)</th>
                <th style="padding: 8px; border: 1px solid #00695c;">Observed Readings (Average of Three Readings)</th>
                <th style="padding: 8px; border: 1px solid #00695c; width: 130px;">Step Factor (KGF)</th>
              </tr>
            </thead>
            <tbody>
              <?php for ($i = 1; $i <= 10; $i++): ?>
              <tr>
                <td style="padding: 6px 8px; border: 1px solid #e2e8f0; text-align: center; font-weight: 700; color: #334155;"><?= $i ?></td>
                <td id="std_div_cell_<?= $i ?>" style="padding: 6px 8px; border: 1px solid #e2e8f0; text-align: center; font-weight: 600; color: #0f766e; background: #f0fdfa;">—</td>
                <td style="padding: 6px 8px; border: 1px solid #e2e8f0;">
                  <input type="number" step="0.01" min="0.01" id="obs<?= $i ?>" placeholder="Enter observed reading" required oninput="recalculateProvingFactor()" style="width: 100%; padding: 6px 8px; border: 1px solid #cbd5e1; border-radius: 4px; font-size: 13px; text-align: center;">
                </td>
                <td id="step_factor_cell_<?= $i ?>" style="padding: 6px 8px; border: 1px solid #e2e8f0; text-align: center; font-family: monospace; font-size: 12px; color: #475569;">—</td>
              </tr>
              <?php endfor; ?>
            </tbody>
          </table>
        </div>

        <div class="title_input_pair" style="margin-top: 14px; margin-bottom: 0; background: #ecfdf5; padding: 10px 12px; border-radius: 6px; border: 1px solid #a7f3d0;">
          <label for="calibFactor" style="color: #065f46; font-weight: 700;">CALCULATED CALIBRATION FACTOR (KGF):</label>
          <input type="text" id="calibFactor" readonly value="0.00000" style="font-weight: 700; color: #065f46; background: #ffffff; border: 1px solid #6ee7b7; font-family: monospace;">
        </div>
      </div>

      <?php include __DIR__ . '/../includes/certificate_loader.php'; ?>
    </form>
  </div>

<script src="<?= APP_URL ?>/assets/js/general-v3.js?v=<?= filemtime(__DIR__ . '/../assets/js/general-v3.js') ?>"></script>
  <script>
    const INSTRUMENT_ID = <?= json_encode($instrumentId) ?>;
    window.INSTRUMENT_SLUG = 'proving_ring';

    const KN_TO_KGF = 101.97162;
    const PROVING_RING_STEPS = {
      '10 kN': [1, 2, 3, 4, 5, 6, 7, 8, 9, 10],
      '25 kN': [2.5, 5, 7.5, 10, 12.5, 15, 17.5, 20, 22.5, 25],
      '30 kN': [3, 6, 9, 12, 15, 18, 21, 24, 27, 30],
      '50 kN': [5, 10, 15, 20, 25, 30, 35, 40, 45, 50]
    };

    function getSelectedProvingSteps() {
      const capEl = document.getElementById('capacity');
      const cap = capEl ? capEl.value : '30 kN';
      return PROVING_RING_STEPS[cap] || PROVING_RING_STEPS['30 kN'];
    }

    function recalculateProvingFactor() {
      const steps = getSelectedProvingSteps();
      let sum = 0;
      let count = 0;

      steps.forEach((loadKn, idx) => {
        const i = idx + 1;
        const obsInput = document.getElementById('obs' + i);
        const factorCell = document.getElementById('step_factor_cell_' + i);
        const obsVal = obsInput ? parseFloat(obsInput.value) : NaN;

        if (!isNaN(obsVal) && obsVal > 0) {
          const factor = (loadKn * KN_TO_KGF) / obsVal;
          sum += factor;
          count++;
          if (factorCell) factorCell.textContent = factor.toFixed(5);
        } else {
          if (factorCell) factorCell.textContent = '—';
        }
      });

      const avgFactor = count > 0 ? (sum / count).toFixed(5) : '0.00000';
      const calibFactorInput = document.getElementById('calibFactor');
      if (calibFactorInput) calibFactorInput.value = avgFactor;
      return avgFactor;
    }

    function updateProvingRingTable() {
      const capEl = document.getElementById('capacity');
      const cap = capEl ? capEl.value : '30 kN';
      const steps = getSelectedProvingSteps();

      steps.forEach((loadKn, idx) => {
        const i = idx + 1;
        const stdCell = document.getElementById('std_div_cell_' + i);
        if (stdCell) stdCell.textContent = `${loadKn}* (${loadKn} kN)`;
      });

      const hint = document.getElementById('provingRingSpecHint');
      if (hint) {
        hint.textContent = `${cap} Ring — Steps: ${steps.join(', ')} kN. Enter Observed Readings to calculate Calibration Factor (KGF).`;
      }
      recalculateProvingFactor();
    }

    function generateSampleProvingReadings() {
      const steps = getSelectedProvingSteps();
      // Target nominal factor around ~4.23 KGF/div (or scaled ~2.1–6.5 depending on capacity)
      const capNum = steps[steps.length - 1];
      const baseFactor = capNum <= 10 ? 1.45 : (capNum <= 25 ? 3.55 : (capNum <= 30 ? 4.233 : 6.95));

      steps.forEach((loadKn, idx) => {
        const i = idx + 1;
        const jitter = 1 + (Math.random() * 0.004 - 0.002);
        const observed = ((loadKn * KN_TO_KGF) / (baseFactor * jitter)).toFixed(1);
        const obsInput = document.getElementById('obs' + i);
        if (obsInput) obsInput.value = observed;
      });
      recalculateProvingFactor();
      const form = document.getElementById('calibrationForm');
      if (form) form.dispatchEvent(new Event('input', { bubbles: true }));
    }

    window.restoreDynamicFormFields = function() {
      updateProvingRingTable();
      recalculateProvingFactor();
    };

    document.addEventListener('DOMContentLoaded', function() {
      const calibUsedInput = document.getElementById('calibInstrumentUsed');
      const urlParams = new URLSearchParams(window.location.search);
      if (calibUsedInput) {
        calibUsedInput.addEventListener('input', () => {
          calibUsedInput.dataset.userEdited = 'true';
        });
        if (!urlParams.get('id') && typeof getMasterDetails === 'function') {
          const m = getMasterDetails('proving_ring_load_cell');
          if (m && m.name && !calibUsedInput.dataset.userEdited) {
            calibUsedInput.value = `${m.name} (${m.range_capacity || '0-2000 KN'}) SR NO ${m.serial_no || 'PR-500KN'}`;
          }
        }
      }
      updateProvingRingTable();
    });

    window.stickerPdfBlob = null;

    window.getFormDetails = function() {
      const useCertCheck = document.getElementById('useCertNoAsSerial');
      const certNo = document.getElementById('certificateNumber') ? document.getElementById('certificateNumber').value : '';
      const serialNoVal = document.getElementById('serialNo') ? document.getElementById('serialNo').value : '';
      const cap = document.getElementById('capacity') ? document.getElementById('capacity').value : '30 kN';
      const steps = PROVING_RING_STEPS[cap] || PROVING_RING_STEPS['30 kN'];
      const calibFactor = recalculateProvingFactor();

      const details = {
        certificateNumber: certNo,
        serialNo: (useCertCheck && useCertCheck.checked) ? certNo : serialNoVal,
        calibrationDate: document.getElementById('calibrationDate') ? document.getElementById('calibrationDate').value.split('-').reverse().join('/') : '',
        nextCalibrationDate: document.getElementById('nextCalibrationDate') ? document.getElementById('nextCalibrationDate').value.split('-').reverse().join('/') : '',
        partyName: document.getElementById('partyName') ? document.getElementById('partyName').value : '',
        capacity: cap,
        make: document.getElementById('make') ? document.getElementById('make').value : 'SHREEJI',
        calibInstrumentUsed: document.getElementById('calibInstrumentUsed') ? document.getElementById('calibInstrumentUsed').value : '',
        siteLocation: document.getElementById('siteLocation') ? document.getElementById('siteLocation').value : '',
        calibFactor: calibFactor,
        steps: steps,
        saveentry: `ProvingRing_${cap.replace(/\s+/g, '')}_${certNo}`
      };
      for (let i = 1; i <= 10; i++) {
        const el = document.getElementById('obs' + i);
        details['obs' + i] = el ? el.value : '';
      }
      return details;
    };

    window.addCertificateDetails = function(doc, details) {
      details = details || {};
      doc.setTextColor(0, 0, 0);
      doc.setDrawColor(0, 0, 0);

      const steps = Array.isArray(details.steps) && details.steps.length === 10
        ? details.steps
        : (PROVING_RING_STEPS[details.capacity] || PROVING_RING_STEPS['30 kN']);
      const capUpper = String(details.capacity || '30 kN').toUpperCase();

      let Yalign = 46;
      doc.setFont('helvetica', 'bold');
      doc.setFontSize(22);
      doc.text('CALIBRATION CERTIFICATE', doc.internal.pageSize.getWidth() / 2, Yalign, { align: 'center' });

      Yalign += 10;
      doc.setFontSize(10.5);
      doc.text(`NO : ${details.certificateNumber || ''}`, 14, Yalign);
      doc.text(`DATE : ${details.calibrationDate || ''}`, 148, Yalign);

      const labelX = 14;
      const colonX = 68;
      const valX = 72;
      const maxValWidth = 196 - valX;

      function drawRow(label, value, gap = 7.5) {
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

      drawRow('NAME OF PARTY', details.partyName || '', 8);
      drawRow('TYPE OF INSTRUMENTS', `PROVING RING OF ${capUpper} CAP.`, 7);
      drawRow('CAPACITY & MAKE', `${capUpper}    ${details.make || ''}`, 7);
      drawRow('SR NO', details.serialNo || '', 7);

      Yalign += 7;
      doc.setFont('helvetica', 'bold');
      doc.setFontSize(10);
      doc.text('DATE OF CALIBRATION', labelX, Yalign);
      doc.text(':', colonX, Yalign);
      doc.text(details.calibrationDate || '', valX, Yalign);
      doc.text(`NEXT DATE : ${details.nextCalibrationDate || ''}`, 138, Yalign);

      drawRow('SITE OF CALIBRATION', details.siteLocation || '', 7);
      drawRow('CALIBRATION INSTRUMENTS USED', details.calibInstrumentUsed || 'PROVING RING CAP 100KN SR NO 061 UETAS CALIBRATED.', 7);

      // Calibration Table matching IMG_3966
      Yalign += 6;
      const rowsData = steps.map((loadKn, idx) => [
        String(idx + 1),
        `${loadKn}*`,
        String(details['obs' + (idx + 1)] || '')
      ]);

      doc.autoTable({
        head: [['SR.\nNO', 'STANDARD PROVING\nREADING DIVN', 'OBSERVED READINGS: AVERAGE\nOF THREE READINGS']],
        body: rowsData,
        startY: Yalign,
        margin: { left: 14, right: 14 },
        theme: 'grid',
        styles: {
          fontSize: 9.2,
          cellPadding: 1.5,
          lineColor: [0, 0, 0],
          textColor: [0, 0, 0],
          lineWidth: 0.25,
          halign: 'center',
          valign: 'middle'
        },
        headStyles: {
          fontSize: 9.2,
          fontStyle: 'bold',
          fillColor: [255, 255, 255],
          textColor: [0, 0, 0],
          lineColor: [0, 0, 0],
          lineWidth: 0.25,
          halign: 'center',
          valign: 'middle'
        },
        columnStyles: {
          0: { cellWidth: 20 },
          1: { cellWidth: 68 },
          2: { cellWidth: 94 }
        }
      });

      let curY = (doc.lastAutoTable ? doc.lastAutoTable.finalY : (Yalign + 64)) + 6.5;
      doc.setFont('helvetica', 'bold');
      doc.setFontSize(9.5);
      doc.text(`NOTE: THREE READINGS ARE INTERPOLATED. CALIBRATION FACTOR ${details.calibFactor || '0.00000'} KGF.`, 14, curY);

      curY += 7.5;
      doc.setFontSize(10.5);
      doc.text('CALIBRATED BY   :   YOGESH B JOSHI', 14, curY);

      doc.text('FOR, ' + (window.PDF_COMPANY_NAME || 'SHREEJI INSTRUMENTS'), 148, 232);
      doc.text('PROPRIETOR', 168, 254);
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
        { label: 'SERIAL NO.', value: details.serialNo || details.certificateNumber || 'N/A' },
        { label: 'MODEL', value: `PROVING RING ${details.capacity || ''}` },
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
