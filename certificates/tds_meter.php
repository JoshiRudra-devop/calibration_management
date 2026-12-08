<?php
require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/schema.php';
requireLogin();

$pageTitle  = 'TDS Meter Calibration';
$activePage = 'certificate';
include __DIR__ . '/../includes/header.php';

$db = getDB();
ensureInstrumentTypesSeeded($db);
$stmt = $db->prepare("SELECT * FROM instrument_types WHERE slug = 'tds_meter' LIMIT 1");
$stmt->execute();
$instrument = $stmt->fetch();
$instrumentId = $instrument['id'] ?? null;
?>

<?php include __DIR__ . '/../includes/certificate_dock.php'; ?>
<div class="container">
    <h2 class="centered">TDS METER CALIBRATION CERTIFICATE</h2>
    <form id="calibrationForm">
      <div class="title_input_pair">
        <label for="certificateNumber">Certificate No:</label>
        <input type="text" id="certificateNumber" required>
      </div>
      <div class="title_input_pair">
        <label for="serialNo">Serial No:</label>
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
        <label for="make">Make:</label>
        <input type="text" id="make" value="HANNA" required>
      </div>
      <div class="title_input_pair">
        <label for="range">Range:</label>
        <input type="text" id="range" value="0 ~ 2000 ppm" required>
      </div>
      <div class="title_input_pair">
        <label for="siteLocation">Site Location:</label>
        <input type="text" id="siteLocation" required>
      </div>

      <!-- TDS Calibration Readings Section -->
      <div style="margin-top: 20px; background: #f8fafc; padding: 15px; border-radius: 8px; border: 1px solid #e2e8f0;">
        <div style="display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 8px;">
          <div>
            <h4 style="margin:0; color: #1e293b;">TDS Calibration Readings (ppm at 25°C):</h4>
            <span style="font-size: 11px; color: #64748b; font-weight: 500;">Accepted Meter Tolerance: <strong>±2.0%</strong> as per IS 3025 (Part 16) / Standard NaCl Solution</span>
          </div>
          <div class="readings-toggle-controls">
            <input type="checkbox" id="useRandomReadings" hidden>
            <button type="button" id="btnToggleRandomReadings" class="readings-toggle-btn" aria-pressed="false">
              <span class="readings-toggle-track"><span class="readings-toggle-thumb"></span></span>
              <span>🎲 Random Readings (±2% Limit)</span>
            </button>
            <button type="button" id="btnRerollRandomReadings" class="readings-reroll-btn" style="display: none;">
              🎲 Re-roll
            </button>
          </div>
        </div>
        <div id="readingsFieldsContainer" style="display: none; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap: 10px; margin-top: 12px;">
          <div class="title_input_pair" style="margin-bottom: 0;">
            <label for="obs1">Point 1 (Std / Observed ppm):</label>
            <div style="display: flex; gap: 6px;">
              <input type="text" id="std1" value="100" placeholder="Std: 100">
              <input type="text" id="obs1" value="100" placeholder="Obs: 100">
            </div>
          </div>
          <div class="title_input_pair" style="margin-bottom: 0;">
            <label for="obs2">Point 2 (Std / Observed ppm):</label>
            <div style="display: flex; gap: 6px;">
              <input type="text" id="std2" value="500" placeholder="Std: 500">
              <input type="text" id="obs2" value="500" placeholder="Obs: 500">
            </div>
          </div>
          <div class="title_input_pair" style="margin-bottom: 0;">
            <label for="obs3">Point 3 (Std / Observed ppm):</label>
            <div style="display: flex; gap: 6px;">
              <input type="text" id="std3" value="1000" placeholder="Std: 1000">
              <input type="text" id="obs3" value="1000" placeholder="Obs: 1000">
            </div>
          </div>
        </div>
      </div>

      <?php include __DIR__ . '/../includes/certificate_loader.php'; ?>
    </form>
  </div>

<script src="<?= APP_URL ?>/assets/js/general-v3.js?v=<?= filemtime(__DIR__ . '/../assets/js/general-v3.js') ?>"></script>
  <script>
    const INSTRUMENT_ID = <?= json_encode($instrumentId) ?>;
    window.INSTRUMENT_SLUG = 'tds_meter';

    function setIdealTdsReadings() {
      const defaults = ['100', '500', '1000'];
      defaults.forEach((val, idx) => {
        const s = document.getElementById('std' + (idx + 1));
        const o = document.getElementById('obs' + (idx + 1));
        if (s) s.value = val;
        if (o) o.value = val;
      });
      const form = document.getElementById('calibrationForm');
      if (form) form.dispatchEvent(new Event('input', { bubbles: true }));
    }

    function generateRandomTdsReadings() {
      [1, 2, 3].forEach(i => {
        const s = document.getElementById('std' + i);
        const o = document.getElementById('obs' + i);
        const stdVal = parseFloat(s ? s.value : '') || [100, 500, 1000][i - 1];
        const maxOffset = Math.max(1, stdVal * 0.015);
        const offset = Math.round(Math.random() * (2 * maxOffset) - maxOffset);
        if (o) o.value = String(Math.round(stdVal + offset));
      });
      const form = document.getElementById('calibrationForm');
      if (form) form.dispatchEvent(new Event('input', { bubbles: true }));
    }

    document.addEventListener('DOMContentLoaded', function() {
      if (typeof setupReadingsToggle === 'function') {
        setupReadingsToggle({
          onIdeal: setIdealTdsReadings,
          onRandom: generateRandomTdsReadings,
          detectCustom: (fd) => {
            const defs = ['100', '500', '1000'];
            return defs.some((d, idx) => {
              const i = idx + 1;
              return (fd['std' + i] && fd['std' + i] !== d) || (fd['obs' + i] && fd['obs' + i] !== d);
            });
          }
        });
      }
    });

    window.stickerPdfBlob = null;

    window.getFormDetails = function() {
      const useCertCheck = document.getElementById('useCertNoAsSerial');
      const certNo = document.getElementById('certificateNumber') ? document.getElementById('certificateNumber').value : '';
      const serialNoVal = document.getElementById('serialNo') ? document.getElementById('serialNo').value : '';
      return {
        certificateNumber: certNo,
        serialNo: (useCertCheck && useCertCheck.checked) ? certNo : serialNoVal,
        calibrationDate: document.getElementById('calibrationDate') ? document.getElementById('calibrationDate').value.split('-').reverse().join('/') : '',
        nextCalibrationDate: document.getElementById('nextCalibrationDate') ? document.getElementById('nextCalibrationDate').value.split('-').reverse().join('/') : '',
        make: document.getElementById('make') ? document.getElementById('make').value : 'HANNA',
        range: document.getElementById('range') ? document.getElementById('range').value : '0 ~ 2000 ppm',
        siteLocation: document.getElementById('siteLocation') ? document.getElementById('siteLocation').value : '',
        partyName: document.getElementById('partyName') ? document.getElementById('partyName').value : '',
        std1: document.getElementById('std1') ? document.getElementById('std1').value : '100',
        obs1: document.getElementById('obs1') ? document.getElementById('obs1').value : '100',
        std2: document.getElementById('std2') ? document.getElementById('std2').value : '500',
        obs2: document.getElementById('obs2') ? document.getElementById('obs2').value : '500',
        std3: document.getElementById('std3') ? document.getElementById('std3').value : '1000',
        obs3: document.getElementById('obs3') ? document.getElementById('obs3').value : '1000',
        saveentry: `TDSMeter_${document.getElementById('partyName') ? document.getElementById('partyName').value : ''}_${certNo}`
      };
    };

    window.addCertificateDetails = function(doc, details) {
      details = details || {};
      doc.setTextColor(0, 0, 0);
      doc.setDrawColor(0, 0, 0);

      let Yalign = 50;
      doc.setFont('helvetica', 'bold');
      doc.setFontSize(23);
      doc.text('CALIBRATION CERTIFICATE', doc.internal.pageSize.getWidth() / 2, Yalign, { align: 'center' });

      doc.setFontSize(11.5);
      doc.text(`DATE:-${details.calibrationDate || ''}`, 155, Yalign += 10);
      doc.text(`REF NO                        :-     ${details.certificateNumber || ''}`, 14, Yalign);

      const partyPrefix = 'NAME OF PARTY            :-     ';
      const partyPrefixWidth = doc.getTextWidth(partyPrefix);
      const partyLines = doc.splitTextToSize(details.partyName || '', 180 - partyPrefixWidth);
      Yalign += 9;
      doc.text(partyPrefix + (partyLines[0] || ''), 14, Yalign);
      for (let i = 1; i < partyLines.length; i++) {
        Yalign += 4.5;
        doc.text(partyLines[i], 14 + partyPrefixWidth, Yalign);
      }

      doc.text('EQUIPMENT NAME         :-     TDS METER', 14, Yalign += 9);
      doc.text('AS PER IS                      :-     IS 3025 (Part 16)', 14, Yalign += 9);
      doc.text(`MAKE  &  RANGE          :-     ${details.make || 'HANNA'}  &  "${details.range || '0 ~ 2000 ppm'}"`, 14, Yalign += 9);
      doc.text(`SERIAL NO                    :-     ${details.serialNo || ''}`, 14, Yalign += 9);
      doc.text(`NEXT DUE DATE           :-     ${details.nextCalibrationDate || ''}`, 14, Yalign += 9);

      const siteLocPrefix = 'SITE LOCATION              :-     ';
      const prefixWidth = doc.getTextWidth(siteLocPrefix);
      const maxWidth = 180 - prefixWidth;
      const siteLocLines = doc.splitTextToSize(details.siteLocation || '', maxWidth);
      doc.text(siteLocPrefix + (siteLocLines[0] || ''), 14, Yalign += 9);
      for (let i = 1; i < siteLocLines.length; i++) {
        doc.text(siteLocLines[i], 14 + prefixWidth, Yalign += 4.5);
      }
      Yalign += 7;

      function buildTdsRow(sr, stdVal, obsVal) {
        const sNum = parseFloat(stdVal);
        const oNum = parseFloat(obsVal);
        let err = '0.0';
        if (!isNaN(sNum) && !isNaN(oNum)) {
          const diff = oNum - sNum;
          err = diff > 0 ? `+${diff.toFixed(1)}` : diff.toFixed(1);
        }
        return [String(sr), `${stdVal} ppm`, `${obsVal} ppm`, `${err} ppm`];
      }

      const calibrationData = [
        buildTdsRow(1, details.std1 || '100', details.obs1 || '100'),
        buildTdsRow(2, details.std2 || '500', details.obs2 || '500'),
        buildTdsRow(3, details.std3 || '1000', details.obs3 || '1000')
      ];

      doc.autoTable({
        head: [['SR NO', 'STANDARD TDS SOLUTION (ppm)', 'TEST METER READING (ppm)', 'ERROR (ppm)']],
        body: calibrationData,
        startY: Yalign,
        margin: { left: 14, right: 14 },
        theme: 'grid',
        styles: {
          fontSize: 9,
          cellPadding: 2,
          textColor: [0, 0, 0],
          lineColor: [0, 0, 0],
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
        }
      });

      let tableEndY = doc.lastAutoTable ? doc.lastAutoTable.finalY : (Yalign + 34);
      doc.setFont('helvetica', 'bold');
      doc.setFontSize(10.5);
      doc.text('CALIBRATED BY: YOGESH B JOSHI', 14, tableEndY += 11);
      doc.setFont('helvetica', 'normal');
      doc.setFontSize(9.5);
      doc.text('NOTE: This Certificate Refers To The Value Obtained At The Time Of Calibration, Environment', 14, tableEndY += 9);
      doc.text('Condition During Calibration 25°C ± 2°C.', 14, tableEndY += 5);
      doc.setFontSize(9);
      doc.text('• REMARKS: This certificate is valid for 12 months from the date of calibration.', 14, tableEndY += 7);
      doc.text('• This certificate refers to the value obtained at the time of calibration.', 14, tableEndY += 4.5);

      doc.setFont('helvetica', 'bold');
      doc.setFontSize(10.5);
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

      const tableLeft = 5;
      const tableTop = 22;
      const tableWidth = width - 10;
      const rowHeight = 14;
      const labelWidth = tableWidth * 0.4;
      const tableData = [
        { label: 'CERT NO.', value: details.certificateNumber || 'N/A' },
        { label: 'PARTY', value: details.partyName || 'N/A' },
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
        const rowCenterY = rowY + rowHeight / 2;
        doc.setFont('times', 'bold');
        doc.setFontSize(9.4);
        doc.setTextColor(...primaryBlue);
        doc.text(row.label, tableLeft + 4, rowCenterY, { baseline: 'middle' });
        doc.setFont('times', 'normal');
        doc.setFontSize(9);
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
