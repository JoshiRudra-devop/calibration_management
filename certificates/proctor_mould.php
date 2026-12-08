<?php
require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/schema.php';
requireLogin();

$pageTitle  = 'Proctor Mould Calibration';
$activePage = 'certificate';
include __DIR__ . '/../includes/header.php';

$db = getDB();
ensureInstrumentTypesSeeded($db);
$stmt = $db->prepare("SELECT * FROM instrument_types WHERE slug = 'proctor_mould' LIMIT 1");
$stmt->execute();
$instrument = $stmt->fetch();
$instrumentId = $instrument['id'] ?? null;
?>

<?php include __DIR__ . '/../includes/certificate_dock.php'; ?>
<div class="container">
    <h2 class="centered">PROCTOR MOULD CALIBRATION CERTIFICATE</h2>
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
        <label for="size">MOULD SIZE (IS 2720 Part 7 &amp; 8 / IS 10074):</label>
        <div style="display: flex; flex-direction: column; gap: 6px; width: 100%;">
          <select id="size" onchange="toggleCustomProctorSize()">
            <option value="100mm dia X 127.3mm Height x 1000cc Volume" selected>Standard (100 mm): 100mm dia × 127.3mm Height × 1000cc Volume</option>
            <option value="150mm ID X 127.3mm Height And 2250cc Volume">Modified / Coarse (150 mm): 150mm ID × 127.3mm Height And 2250cc Volume</option>
            <option value="CUSTOM">Custom Size...</option>
          </select>
          <input type="text" id="customSize" placeholder="Enter custom Proctor Mould specification" style="display: none;">
        </div>
      </div>
      <div class="title_input_pair">
        <label for="siteLocation">Site Location:</label>
        <input type="text" id="siteLocation" required>
      </div>

      <?php include __DIR__ . '/../includes/certificate_loader.php'; ?>
    </form>
  </div>

<script src="<?= APP_URL ?>/assets/js/general-v3.js?v=<?= filemtime(__DIR__ . '/../assets/js/general-v3.js') ?>"></script>
  <script>
    const INSTRUMENT_ID = <?= json_encode($instrumentId) ?>;
    window.INSTRUMENT_SLUG = 'proctor_mould';

    function toggleCustomProctorSize() {
      const sizeSel = document.getElementById('size');
      const customInput = document.getElementById('customSize');
      if (!sizeSel || !customInput) return;
      const isCustom = sizeSel.value === 'CUSTOM';
      customInput.style.display = isCustom ? 'block' : 'none';
      customInput.required = isCustom;
    }

    function getSelectedProctorSize() {
      const sizeSel = document.getElementById('size');
      const customInput = document.getElementById('customSize');
      if (!sizeSel) return '100mm dia X 127.3mm Height x 1000cc Volume';
      if (sizeSel.value === 'CUSTOM') {
        return (customInput && customInput.value.trim()) ? customInput.value.trim() : '';
      }
      return sizeSel.value;
    }

    window.restoreDynamicFormFields = function(formData) {
      if (!formData) return;
      const sizeSel = document.getElementById('size');
      const customInput = document.getElementById('customSize');
      if (sizeSel && formData.size && formData.size !== 'CUSTOM') {
        const hasOption = Array.from(sizeSel.options).some(opt => opt.value === formData.size);
        if (!hasOption) {
          sizeSel.value = 'CUSTOM';
          if (customInput) customInput.value = formData.size;
        }
      }
      toggleCustomProctorSize();
    };

    window.stickerPdfBlob = null;

    window.getFormDetails = function() {
      const useCertCheck = document.getElementById('useCertNoAsSerial');
      const certNo = document.getElementById('certificateNumber') ? document.getElementById('certificateNumber').value : '';
      const serialNoVal = document.getElementById('serialNo') ? document.getElementById('serialNo').value : '';
      const partyName = document.getElementById('partyName') ? document.getElementById('partyName').value : '';
      return {
        certificateNumber: certNo,
        serialNo: (useCertCheck && useCertCheck.checked) ? certNo : serialNoVal,
        calibrationDate: document.getElementById('calibrationDate') ? document.getElementById('calibrationDate').value.split('-').reverse().join('/') : '',
        nextCalibrationDate: document.getElementById('nextCalibrationDate') ? document.getElementById('nextCalibrationDate').value.split('-').reverse().join('/') : '',
        partyName: partyName,
        size: getSelectedProctorSize(),
        siteLocation: document.getElementById('siteLocation') ? document.getElementById('siteLocation').value : '',
        saveentry: `ProctorMould_${partyName}_${certNo}`
      };
    };

    window.addCertificateDetails = function(doc, details) {
      details = details || {};
      doc.setTextColor(0, 0, 0);
      doc.setDrawColor(0, 0, 0);

      let Yalign = 48;
      const pageWidth = doc.internal.pageSize.getWidth();

      doc.setFont('helvetica', 'bold');
      doc.setFontSize(22);
      doc.text('CALIBRATION CERTIFICATE', pageWidth / 2, Yalign, { align: 'center' });

      // Certification statement paragraphs matching reference certificate
      doc.setFont('helvetica', 'normal');
      doc.setFontSize(10.5);
      const maxParaWidth = pageWidth - 28;
      const para1 = (window.PDF_COMPANY_NAME || 'Shreeji Instrument') + ' :- Calibration Laboratory Certifies That The Instrument Has Been Inspected, Tested And Calibrated In Accordance With The Documented Procedures Using Measuring And Test Equipment, Which Are Traceable To Standard And Of The International Accepted Standard.';
      const para1Lines = doc.splitTextToSize(para1, maxParaWidth);
      Yalign += 11;
      doc.text(para1Lines, 14, Yalign);
      Yalign += para1Lines.length * 5.2 + 3;

      const para2 = "We Hereby Certify That The Equipment Mentioned Below Meets The Specification And The Result Of The Traceability Is Carried Out In Accordance To Our Company's Standard.";
      const para2Lines = doc.splitTextToSize(para2, maxParaWidth);
      doc.text(para2Lines, 14, Yalign);
      Yalign += para2Lines.length * 5.2 + 8;

      // Certificate Number & Date row
      doc.setFont('helvetica', 'bold');
      doc.setFontSize(11.5);
      doc.text(`NO. ${details.certificateNumber || ''}`, 14, Yalign);
      doc.text(`DATE:- ${details.calibrationDate || ''}`, 145, Yalign);

      const labelX = 14;
      const colonX = 68;
      const valX = 73;
      const maxValWidth = 196 - valX;

      function drawDetailRow(label, value, gap = 11) {
        Yalign += gap;
        doc.setFont('helvetica', 'bold');
        doc.setFontSize(11);
        doc.text(label, labelX, Yalign);
        doc.text(':-', colonX, Yalign);
        const lines = doc.splitTextToSize(String(value || ''), maxValWidth);
        doc.text(lines[0] || '', valX, Yalign);
        for (let i = 1; i < lines.length; i++) {
          Yalign += 5.5;
          doc.text(lines[i], valX, Yalign);
        }
      }

      drawDetailRow('NAME OF PARTY', details.partyName || '', 12);
      drawDetailRow('TYPE OF MACHINE', 'Proctor Mould', 11);
      drawDetailRow('SIZE', details.size || '', 11);
      drawDetailRow('SERIAL.NO', details.serialNo || '', 11);
      drawDetailRow('SITE LOCATION', details.siteLocation || '', 11);
      drawDetailRow('CALIBRATION DATE', details.calibrationDate || '', 11);
      drawDetailRow('NEXT DUE DATE', details.nextCalibrationDate || '', 11);
      drawDetailRow('CALIBRATION BY', 'YOGESH B JOSHI', 11);

      doc.setFont('helvetica', 'bold');
      doc.setFontSize(10.5);
      doc.text('For, ' + (window.PDF_COMPANY_NAME || 'SHREEJI INSTRUMENT'), 148, 232);
      doc.text('Proprietor', 168, 254);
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

      const shortModel = (details.size || '').includes('150') ? 'PROCTOR MOULD (150mm)' : 'PROCTOR MOULD (100mm)';
      const tableLeft = 15;
      const tableTop = 24;
      const tableWidth = width - 30;
      const rowHeight = 13;
      const labelWidth = tableWidth * 0.4;
      const tableData = [
        { label: 'SERIAL NO.', value: details.serialNo || details.certificateNumber || 'N/A' },
        { label: 'MODEL', value: shortModel },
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
