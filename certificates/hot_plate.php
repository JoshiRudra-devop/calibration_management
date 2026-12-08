<?php
require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/schema.php';
requireLogin();

$pageTitle  = 'Electrical Hot Plate Calibration';
$activePage = 'certificate';
include __DIR__ . '/../includes/header.php';

$db = getDB();
ensureInstrumentTypesSeeded($db);
$stmt = $db->prepare("SELECT * FROM instrument_types WHERE slug = 'hot_plate' LIMIT 1");
$stmt->execute();
$instrument = $stmt->fetch();
$instrumentId = $instrument['id'] ?? null;
?>

<?php include __DIR__ . '/../includes/certificate_dock.php'; ?>
<div class="container">
    <h2 class="centered">ELECTRICAL HOT PLATE CALIBRATION CERTIFICATE</h2>
    <form id="calibrationForm">
      <div class="title_input_pair">
        <label for="certificateNumber">Certificate No:</label>
        <input type="text" id="certificateNumber" required>
      </div>
      <div class="title_input_pair">
        <label for="serialNo">Serial No (Sticker / Ref):</label>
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
        <label for="capacity">CAPACITY:</label>
        <input type="text" id="capacity" value="0 TO 100" placeholder="e.g. 0 TO 100" required>
      </div>
      <div class="title_input_pair">
        <label for="make">MAKE:</label>
        <input type="text" id="make" value="SHREEJI" placeholder="e.g. SHREEJI" required>
      </div>
      <div class="title_input_pair">
        <label for="siteLocation">Site Location:</label>
        <input type="text" id="siteLocation" required>
      </div>

      <!-- Hot Plate Temperature Readings Section -->
      <div style="margin-top: 20px; background: #f8fafc; padding: 15px; border-radius: 8px; border: 1px solid #e2e8f0;">
        <div style="display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 8px;">
          <div>
            <h4 style="margin:0; color: #1e293b;">Temperature Readings (°C):</h4>
            <span style="font-size: 11px; color: #64748b; font-weight: 500;">10-point standard vs 1st Bucket "A" temperature comparison</span>
          </div>
          <div class="readings-toggle-controls">
            <input type="checkbox" id="useRandomReadings" hidden>
            <button type="button" id="btnToggleRandomReadings" class="readings-toggle-btn" aria-pressed="false">
              <span class="readings-toggle-track"><span class="readings-toggle-thumb"></span></span>
              <span>🎲 Random Readings (±1°C)</span>
            </button>
            <button type="button" id="btnRerollRandomReadings" class="readings-reroll-btn" style="display: none;">
              🎲 Re-roll
            </button>
          </div>
        </div>
        <div id="readingsFieldsContainer" style="display: none; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap: 10px; margin-top: 12px;">
          <?php for ($i = 1; $i <= 10; $i++): $t = $i * 10; ?>
          <div class="title_input_pair" style="margin-bottom: 0;">
            <label for="std<?= $i ?>">Point <?= $i ?> (Std / Bucket "A"):</label>
            <div style="display: flex; gap: 6px;">
              <input type="text" id="std<?= $i ?>" value="<?= $t ?>" placeholder="Std: <?= $t ?>" aria-label="Standard Temperature <?= $i ?>">
              <input type="text" id="obs<?= $i ?>" value="<?= $t ?>" placeholder='Bucket "A": <?= $t ?>' aria-label="Bucket A Temperature <?= $i ?>">
            </div>
          </div>
          <?php endfor; ?>
        </div>
      </div>

      <?php include __DIR__ . '/../includes/certificate_loader.php'; ?>
    </form>
  </div>

<script src="<?= APP_URL ?>/assets/js/general-v3.js?v=<?= filemtime(__DIR__ . '/../assets/js/general-v3.js') ?>"></script>
  <script>
    const INSTRUMENT_ID = <?= json_encode($instrumentId) ?>;
    window.INSTRUMENT_SLUG = 'hot_plate';

    function setIdealHotPlateReadings() {
      for (let i = 1; i <= 10; i++) {
        const temp = String(i * 10);
        const stdEl = document.getElementById('std' + i);
        const obsEl = document.getElementById('obs' + i);
        if (stdEl) stdEl.value = temp;
        if (obsEl) obsEl.value = temp;
      }
      const form = document.getElementById('calibrationForm');
      if (form) form.dispatchEvent(new Event('input', { bubbles: true }));
    }

    function generateRandomHotPlateReadings() {
      for (let i = 1; i <= 10; i++) {
        const base = i * 10;
        const offset = Math.round((Math.random() * 2 - 1) * 10) / 10;
        const stdEl = document.getElementById('std' + i);
        const obsEl = document.getElementById('obs' + i);
        if (stdEl) stdEl.value = String(base);
        if (obsEl) obsEl.value = Number.isInteger(base + offset) ? String(base + offset) : (base + offset).toFixed(1);
      }
      const form = document.getElementById('calibrationForm');
      if (form) form.dispatchEvent(new Event('input', { bubbles: true }));
    }

    document.addEventListener('DOMContentLoaded', function() {
      if (typeof setupReadingsToggle === 'function') {
        setupReadingsToggle({
          onIdeal: setIdealHotPlateReadings,
          onRandom: generateRandomHotPlateReadings,
          detectCustom: (fd) => {
            for (let i = 1; i <= 10; i++) {
              const t = String(i * 10);
              if ((fd['std' + i] && fd['std' + i] !== t) || (fd['obs' + i] && fd['obs' + i] !== t)) return true;
            }
            return false;
          }
        });
      }
    });

    window.stickerPdfBlob = null;

    window.getFormDetails = function() {
      const useCertCheck = document.getElementById('useCertNoAsSerial');
      const certNo = document.getElementById('certificateNumber') ? document.getElementById('certificateNumber').value : '';
      const serialNoVal = document.getElementById('serialNo') ? document.getElementById('serialNo').value : '';
      const details = {
        certificateNumber: certNo,
        serialNo: (useCertCheck && useCertCheck.checked) ? certNo : serialNoVal,
        calibrationDate: document.getElementById('calibrationDate') ? document.getElementById('calibrationDate').value.split('-').reverse().join('/') : '',
        nextCalibrationDate: document.getElementById('nextCalibrationDate') ? document.getElementById('nextCalibrationDate').value.split('-').reverse().join('/') : '',
        partyName: document.getElementById('partyName') ? document.getElementById('partyName').value : '',
        capacity: document.getElementById('capacity') ? document.getElementById('capacity').value : '0 TO 100',
        make: document.getElementById('make') ? document.getElementById('make').value : 'SHREEJI',
        siteLocation: document.getElementById('siteLocation') ? document.getElementById('siteLocation').value : '',
        saveentry: `HotPlate_${document.getElementById('partyName') ? document.getElementById('partyName').value : ''}_${certNo}`
      };
      for (let i = 1; i <= 10; i++) {
        const stdEl = document.getElementById('std' + i);
        const obsEl = document.getElementById('obs' + i);
        details['std' + i] = stdEl ? stdEl.value : String(i * 10);
        details['obs' + i] = obsEl ? obsEl.value : String(i * 10);
      }
      return details;
    };

    window.addCertificateDetails = function(doc, details) {
      details = details || {};
      doc.setTextColor(0, 0, 0);
      doc.setDrawColor(0, 0, 0);

      let Yalign = 48;
      doc.setFont('helvetica', 'bold');
      doc.setFontSize(22);
      doc.text('CALIBRATION CERTIFICATE', doc.internal.pageSize.getWidth() / 2, Yalign, { align: 'center' });

      Yalign += 11;
      doc.setFontSize(11);
      doc.text(`NO : ${details.certificateNumber || ''}`, 14, Yalign);
      doc.text(`DATE : ${details.calibrationDate || ''}`, 145, Yalign);

      const labelX = 14;
      const colonX = 68;
      const valX = 73;
      const maxValWidth = 196 - valX;

      function drawLabeledRow(label, value, gapBefore = 8) {
        Yalign += gapBefore;
        doc.setFont('helvetica', 'bold');
        doc.setFontSize(10.5);
        doc.text(label, labelX, Yalign);
        doc.text(':', colonX, Yalign);
        const lines = doc.splitTextToSize(String(value || ''), maxValWidth);
        doc.text(lines[0] || '', valX, Yalign);
        for (let i = 1; i < lines.length; i++) {
          Yalign += 5;
          doc.text(lines[i], valX, Yalign);
        }
      }

      const makeFormatted = details.make
        ? (details.make.trim().startsWith('"') ? details.make.trim() : `"${details.make.trim()}"`)
        : '"SHREEJI"';
      const capMakeText = `${details.capacity || '0 TO 100'}   ${makeFormatted}`;

      drawLabeledRow('NAME OF PARTY', details.partyName || '', 9);
      drawLabeledRow('TYPE OF INSTRUMENTS', 'ELECTRICAL HOT PLATE', 8);
      drawLabeledRow('CAPACITY & MAKE', capMakeText, 8);
      drawLabeledRow('SITE LOCATION', details.siteLocation || '', 8);
      drawLabeledRow('DATE OF CALIBRATION', details.calibrationDate || '', 8);
      drawLabeledRow('NEXT DATE', details.nextCalibrationDate || '', 8);

      // Reference-image 3-column table: SR.NO | STANDARD TEMPERATURE | STANDARD TEMPERATURE BY 1 St Bucket "A"
      Yalign += 8;
      const rowsData = [];
      for (let i = 1; i <= 10; i++) {
        rowsData.push([
          String(i),
          String(details['std' + i] || (i * 10)),
          String(details['obs' + i] || (i * 10))
        ]);
      }

      doc.autoTable({
        head: [['SR.NO', 'STANDARD TEMPERATURE', 'STANDARD TEMPERATURE\nBY 1 St Bucket "A"']],
        body: rowsData,
        startY: Yalign,
        margin: { left: 14, right: 14 },
        theme: 'grid',
        styles: {
          fontSize: 9.5,
          cellPadding: 1.8,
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
          0: { cellWidth: 22 },
          1: { cellWidth: 75 },
          2: { cellWidth: 85 }
        }
      });

      const tableEndY = doc.lastAutoTable ? doc.lastAutoTable.finalY : (Yalign + 68);
      const calibY = Math.min(Math.max(tableEndY + 11, 200), 218);

      doc.setFont('helvetica', 'bold');
      doc.setFontSize(10.5);
      doc.text('CALIBRATED BY   :   YOGESH B JOSHI', 14, calibY);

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
        { label: 'MODEL', value: details.make ? `HOT PLATE (${details.make})` : 'HOT PLATE' },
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
