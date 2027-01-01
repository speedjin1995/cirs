<?php
// Set proper error reporting for character encoding issues
error_reporting(E_ALL);
ini_set('display_errors', 1);
ini_set('default_charset', 'UTF-8');
mb_internal_encoding('UTF-8');
mb_http_output('UTF-8');

require_once 'db_connect.php';
require_once 'requires/lookup.php';
require_once '../vendor/autoload.php'; 

use setasign\Fpdi\Fpdi;

class PDFWithEllipse extends \setasign\Fpdi\Fpdi {
    
    public function __construct($orientation = 'P', $unit = 'mm', $size = 'A4') {
        parent::__construct($orientation, $unit, $size);
        // Enable auto page break
        $this->SetAutoPageBreak(true, 10);
    }
    
    // Override Text method to handle special characters
    public function Text($x, $y, $txt) {
        $txt = sanitizeForPDF($txt);
        parent::Text($x, $y, $txt);
    }
    
    // Override Cell method to handle special characters
    public function Cell($w, $h = 0, $txt = '', $border = 0, $ln = 0, $align = '', $fill = false, $link = '') {
        $txt = sanitizeForPDF($txt);
        parent::Cell($w, $h, $txt, $border, $ln, $align, $fill, $link);
    }
    
    // Override Write method to handle special characters
    public function Write($h, $txt, $link = '') {
        $txt = sanitizeForPDF($txt);
        parent::Write($h, $txt, $link);
    }
    
    // Override MultiCell method to handle special characters
    public function MultiCell($w, $h, $txt, $border = 0, $align = 'J', $fill = false) {
        $txt = sanitizeForPDF($txt);
        parent::MultiCell($w, $h, $txt, $border, $align, $fill);
    }
    
    // Custom Ellipse function using Bézier curves
    function Ellipse($x, $y, $rx, $ry, $style='D', $fillColor = [255, 255, 255]) {
        $k = $this->k;
        $hp = $this->h;
        $op = ($style == 'F') ? 'f' : (($style == 'FD' || $style == 'DF') ? 'B' : 'S');
        $lx = 4 / 3 * (M_SQRT2 - 1) * $rx;
        $ly = 4 / 3 * (M_SQRT2 - 1) * $ry;
    
        // Set fill color if provided (assuming it's in RGB format)
        $this->SetFillColor($fillColor[0], $fillColor[1], $fillColor[2]);
    
        // Start the path
        $this->_out(sprintf('%.2F %.2F m', ($x + $rx) * $k, ($hp - $y) * $k));
        $this->_out(sprintf('%.2F %.2F %.2F %.2F %.2F %.2F c', 
            ($x + $rx) * $k, ($hp - ($y - $ly)) * $k,
            ($x + $lx) * $k, ($hp - ($y - $ry)) * $k,
            $x * $k, ($hp - ($y - $ry)) * $k));
        $this->_out(sprintf('%.2F %.2F %.2F %.2F %.2F %.2F c', 
            ($x - $lx) * $k, ($hp - ($y - $ry)) * $k,
            ($x - $rx) * $k, ($hp - ($y - $ly)) * $k,
            ($x - $rx) * $k, ($hp - $y) * $k));
        $this->_out(sprintf('%.2F %.2F %.2F %.2F %.2F %.2F c', 
            ($x - $rx) * $k, ($hp - ($y + $ly)) * $k,
            ($x - $lx) * $k, ($hp - ($y + $ry)) * $k,
            $x * $k, ($hp - ($y + $ry)) * $k));
        $this->_out(sprintf('%.2F %.2F %.2F %.2F %.2F %.2F c', 
            ($x + $lx) * $k, ($hp - ($y + $ry)) * $k,
            ($x + $rx) * $k, ($hp - ($y + $ly)) * $k,
            ($x + $rx) * $k, ($hp - $y) * $k));
    
        // Output the path with fill or stroke
        $this->_out($op);
    }    
}

$compids = '1';
$compname = 'SYNCTRONIX TECHNOLOGY (M) SDN BHD';
$compcert = 'PBJ000167/2019';
$compexp = '2027-09-28';
$compiemail = 'admin@synctronix.com.my';

$select_stmt2 = $db->prepare("SELECT * FROM companies WHERE id = '1'");
$select_stmt2->execute();
$result2 = $select_stmt2->get_result();

if ($res2 = $result2->fetch_assoc()) {
    $compname = sanitizeForPDF($res2['name']);
    $compaddress = sanitizeForPDF(str_replace(["\r", "\n"], '', $res2['address']));
    $compcert = sanitizeForPDF($res2['certno_lesen']);
    $compexp = $res2['tarikh_luput'];
    $noDaftarSyarikat = sanitizeForPDF($res2['old_roc']);
    $baseUploadDir = realpath(dirname(__DIR__, 2));
    $companySignature = $res2['signature'];
    
    if (isset($companySignature) && $companySignature!=null && $companySignature!=""){
        $select_stmtF = $db->prepare("SELECT * FROM files WHERE id = '$companySignature'");
        $select_stmtF->execute();
        $resultF = $select_stmtF->get_result();
        
        if ($resF = $resultF->fetch_assoc()) {
            $companySignature = $baseUploadDir . '/' . $resF['filepath'];
        }
        $select_stmtF->close();
    }
}
$select_stmt2->close();

// Filter the excel data 
function filterData(&$str){ 
    $str = preg_replace("/\t/", "\\t", $str); 
    $str = preg_replace("/\r?\n/", "\\n", $str); 
    if(strstr($str, '"')) $str = '"' . str_replace('"', '""', $str) . '"'; 
}

// Function to properly handle special characters for PDF output
function sanitizeForPDF($str) {
    if (empty($str)) return '';
    
    // Ensure UTF-8 encoding
    if (!mb_check_encoding($str, 'UTF-8')) {
        $str = mb_convert_encoding($str, 'UTF-8', 'UTF-8');
    }
    
    // Convert HTML entities to their character equivalents
    $str = html_entity_decode($str, ENT_QUOTES | ENT_HTML5, 'UTF-8');
    
    // Handle common special characters that might cause PDF issues
    $replacements = [
        '\u2018' => "'",  // Smart single quote left
        '\u2019' => "'",  // Smart single quote right
        '\u201c' => '"',  // Smart double quote left
        '\u201d' => '"',  // Smart double quote right
        '\u2013' => '-',  // En dash
        '\u2014' => '-',  // Em dash
        '\u2026' => '...',  // Ellipsis
        '\u00ae' => '(R)',  // Registered trademark
        '\u2122' => '(TM)', // Trademark
        '\u00a9' => '(C)',  // Copyright
        chr(8216) => "'",  // Smart single quote left
        chr(8217) => "'",  // Smart single quote right
        chr(8220) => '"',  // Smart double quote left
        chr(8221) => '"',  // Smart double quote right
        chr(8211) => '-',  // En dash
        chr(8212) => '-',  // Em dash
        chr(8230) => '...',  // Ellipsis
    ];
    
    $str = str_replace(array_keys($replacements), array_values($replacements), $str);
    
    // Convert to Windows-1252 (ISO-8859-1 extended) for FPDF compatibility
    // This handles most Western European characters
    $str = mb_convert_encoding($str, 'Windows-1252', 'UTF-8');
    
    // Remove any remaining problematic characters
    $str = preg_replace('/[^\x20-\x7E\x80-\xFF]/', '', $str);
    
    return $str;
}

// Function to safely decode JSON with special character handling
function safeJsonDecode($json, $assoc = false) {
    if (empty($json)) return $assoc ? [] : null;
    
    // Ensure proper UTF-8 encoding before decoding
    if (!mb_check_encoding($json, 'UTF-8')) {
        $json = mb_convert_encoding($json, 'UTF-8', 'auto');
    }
    
    $decoded = json_decode($json, $assoc);
    
    // Check for JSON errors
    if (json_last_error() !== JSON_ERROR_NONE) {
        error_log("JSON decode error: " . json_last_error_msg() . " for data: " . substr($json, 0, 100));
        return $assoc ? [] : null;
    }
    
    return $decoded;
}

// Function to safely process address fields
function processAddressField($field) {
    if (empty($field)) return '';
    return sanitizeForPDF(trim($field));
}

// Function to safely execute database queries with proper character handling
function safeDbQuery($db, $query) {
    $result = mysqli_query($db, $query);
    
    if (!$result) {
        error_log("Database query error: " . mysqli_error($db) . " for query: " . $query);
        return false;
    }
    
    return $result;
}

// Function to safely fetch associative array with character encoding
function safeFetchAssoc($result) {
    $row = mysqli_fetch_assoc($result);
    
    if (!$row) return false;
    
    // Ensure all string values are properly encoded
    foreach ($row as $key => $value) {
        if (is_string($value) && !empty($value)) {
            // Convert to UTF-8 if not already
            if (!mb_check_encoding($value, 'UTF-8')) {
                $row[$key] = mb_convert_encoding($value, 'UTF-8', 'auto');
            }
        }
    }
    
    return $row;
}

if(isset($_GET['userID'], $_GET["file"], $_GET["validator"], $_GET['actualPrintDate'], $_GET['status'])){
    $id = $_GET['userID'];
    $file = $_GET['file'];
    $status = $_GET['status'];
    $validator = strtoupper($_GET['validator']);
    $actualPrintDate = $_GET['actualPrintDate'];
    $tickImage = '../assets/tick.png';
    $dmsbLogo = '../assets/DMCM.jpeg';
    $isTribumi = ($_GET['formType'] ?? '') === 'TRIBUMI';
    $deFormPrefix = $isTribumi ? 'forms/Tribumi/TRIBUMI_' : 'forms/DE_Metrology/DMSB_';
    $deFormName = $isTribumi ? 'tribumi' : 'de_metrology';
    $currentDateTime = date('d/m/Y - h:i:sA');  // Format: DD/MM/YYYY - HH:MM:SS AM/PM
    $currentDate = date('d/m/Y');  // Format: DD/MM/YYYY
    $currentTime = date('h:i:sA');  // Format: HH:MM:SS AM/PM

    if($file == 'ATK' && $validator == 'METROLOGY'){
        $fillFile = 'forms/Metrology/ATK_FORM.pdf';
        $pdf = new PDFWithEllipse();
        $pageCount = $pdf->setSourceFile($fillFile);

        $select_stmt = $db->prepare("SELECT * FROM stamping A LEFT JOIN stamping_ext B ON A.id = B.stamp_id WHERE A.id = ?");

        // Check if the statement is prepared successfully
        if ($select_stmt) {
            // Bind variables to the prepared statement
            $select_stmt->bind_param('s', $id); // 'i' indicates the type of $id (integer)
            $select_stmt->execute();
            $result = $select_stmt->get_result();
            $message = '';
            
            if ($res = $result->fetch_assoc()) {
                $loadcells = safeJsonDecode($res['load_cells_info'], true);
                # HQ Address
                $customer = $res['customers'];
                $customerQuery = "SELECT * FROM customers WHERE id = $customer";
                $customerDetail = mysqli_query($db, $customerQuery);
                $customerRow = mysqli_fetch_assoc($customerDetail);

                $hqAddress1 = null;
                $hqAddress2 = null;
                $hqAddress3 = null;
                $hqAddress4 = null;
                $hqAddress5 = null;

                if(!empty($customerRow)){
                    $hqAddress1 = $customerRow['customer_address'];
                    $hqAddress2 = $customerRow['address2'];
                    $hqAddress3 = $customerRow['address3'];
                    $hqAddress4 = $customerRow['address4'];
                    $hqAddress5 = $customerRow['address5'];
                }

                # Branch Address
                $branch = null;
                $address1 = null;
                $address2 = null;
                $address3 = null;
                $address4 = null;
                $address5 = null;
                $pic = null;
                $pic_phone = null;

                if($res['branch'] != null && $res['branch'] != ''){
                    $branch = $res['branch'];
                    $branchQuery = "SELECT * FROM branches WHERE id = $branch";
                    $branchDetail = mysqli_query($db, $branchQuery);
                    $branchRow = mysqli_fetch_assoc($branchDetail);
                    
                    if(!empty($branchRow)){
                        $address1 = $branchRow['address'];
                        $address2 = $branchRow['address2'];
                        $address3 = $branchRow['address3'];
                        $address4 = $branchRow['address4'];
                        $address5 = $branchRow['address5'];
                        $pic = $branchRow['pic'];
                        $pic_phone = $branchRow['pic_contact'];
                    }
                }

                if ($status == 'Complete'){
                    $actualPrintDate = date("d/m/Y", strtotime($res['stamping_date']));
                }
                
                for ($pageNo = 1; $pageNo <= $pageCount; $pageNo++) {
                    $templateId = $pdf->importPage($pageNo);
                    $pdf->AddPage();
                    $pdf->useTemplate($templateId);
                
                    // Fill in the fields for the current page
                    $pdf->SetFont('Helvetica', '', 10);
                    
                    // Example field placements for each page (you'll adjust these according to your PDF)
                    if ($pageNo == 1) {
                        // Fill in the fields at the appropriate positions
                        $pdf->SetFont('', 'B', 10); // B stands for Bold
                        $pdf->SetXY(24.599, 40); // Adjust these coordinates for each field
                        $pdf->Write(0, searchCustNameById($res['customers'], $db));
                        $pdf->SetFont('', '', 10); // B stands for Bold

                        // Continue writing the rest of the text in normal font
                        $pdf->SetXY(24.599, 47); // Adjust these coordinates for each field
                        $pdf->Write(0, $hqAddress1 . ' ' . $hqAddress2);

                        $pdf->SetXY(24.599, 53.5); // Adjust these coordinates for each field
                        $pdf->Write(0, $hqAddress3.' '.$hqAddress4);

                        $pdf->SetXY(24.599, 60); // Adjust these coordinates for each field
                        $pdf->Write(0, $hqAddress5);

                        $pdf->SetXY(24.599, 72.5); // Adjust these coordinates for each field
                        $pdf->Write(0, $address1.' '.$address2);

                        $pdf->SetXY(24.599, 79); // Adjust these coordinates for each field
                        $pdf->Write(0, $address3.' '.$address4);

                        $pdf->SetXY(24.599, 85); // Adjust these coordinates for each field
                        $pdf->Write(0, $address5);

                        $pdf->SetXY(75, 104); // Adjust for {Company_Name}
                        $pdf->Write(0, $compname);

                        $pdf->SetXY(50, 109.5); // Adjust for {No_Lesen}
                        $pdf->Write(0, $compcert);

                        $pdf->SetXY(155, 109.5); // Adjust for {Tarikh_Tamat_Lesen}
                        $pdf->Write(0, $compexp);

                        $pdf->SetXY(72, 115); // Adjust for {Nama_Wakil_Pembaik}
                        $pdf->Write(0, searchStaffNameById($res['assignTo'], $db));

                        $pdf->SetXY(135, 115); // Adjust for {No_KP}
                        $pdf->Write(0, searchStaffICById($res['assignTo'], $db));

                        $pdf->SetXY(68, 129); // Adjust for {Penentusahan_Baru}
                        $pdf->Write(0, $res['penentusan_baru']);

                        $pdf->SetXY(158, 129); // Adjust for {Penentusahan_Semula}
                        $pdf->Write(0, $res['penentusan_semula']);

                        if($res['kelulusan_mspk'] == 'YES'){
                            $pdf->Image($tickImage, 47, 148, 6); // Adjust for {NoKelulusan_MSPK}
                        }
                        else{
                            $pdf->Image($tickImage, 47, 153, 6); // Adjust for {NoKelulusan_MSPK}
                        }
                        
                        $pdf->SetXY(110, 151); // Adjust for {NoKelulusan_MSPK}
                        $pdf->Write(0, ": ".$res['no_kelulusan']);

                        $pdf->SetXY(71, 174); // Adjust for {Pembuat_Negara_Asal}
                        $pdf->Write(0, searchCountryById($res['make_in'], $db));

                        $pdf->SetXY(133, 174); // Adjust for {Jenama}
                        $pdf->Write(0, searchBrandNameById($res['brand'], $db));

                        $pdf->SetXY(42, 178.5); // Adjust for {Model#1}
                        $pdf->Write(0, searchModelNameById($res['model'], $db));

                        $pdf->SetXY(135, 178.5); // Adjust for {No_Siri}
                        $pdf->Write(0, $res['serial_no']);

                        $pdf->SetXY(75, 193); // Adjust for {Pembuat_Negara_Asal_2}
                        $pdf->Write(0, searchCountryById($res['platform_country'], $db));

                        $pdf->SetXY(160, 193); // Adjust for {Jenis_Steel_Concrete}
                        $pdf->Write(0, $res['platform_type']);

                        $pdf->SetFont('', '', 8); // B stands for Bold
                        $pdf->SetXY(75, 199.5); // Adjust for {size}
                        $pdf->Write(0, searchSizeNameById($res['size'], $db));

                        $pdf->SetFont('', '', 10); // B stands for Bold
                        $pdf->SetXY(62, 205); // Adjust for {size}
                        $pdf->Write(0, $res['other_info']);

                        if($res['jenis_pelantar'] == 'Pit'){
                            $pdf->Ellipse(145, 200, 4, 3, 'D', [200, 255, 200]);
                        }
                        else{
                            $pdf->Ellipse(156, 200, 7, 3, 'D', [200, 255, 200]);
                        }

                        $pdf->SetXY(72, 218.5); // Adjust for {Pembuat_Negara_Asal_3}
                        $pdf->Write(0, searchCountryById($res['load_cell_country'], $db));

                        $pdf->SetXY(151, 218.5); // Adjust for {Bilangan_Load_Cell}
                        $pdf->Write(0, $res['load_cell_no']);

                        $count = 0;
                        for($i=0; $i<count($loadcells); $i++){
                            $pdf->SetXY(24, 233 + $count); // Adjust for {Bilangan_Load_Cell}
                            $pdf->Write(0, $loadcells[$i]['no']);

                            $pdf->SetXY(31, 233 + $count); // Adjust for {Bilangan_Load_Cell}
                            $pdf->Write(0, $loadcells[$i]['loadCellBrand']);

                            $pdf->SetXY(72, 233 + $count); // Adjust for {Bilangan_Load_Cell}
                            $pdf->Write(0, $loadcells[$i]['loadCellModel']);

                            $pdf->SetXY(111, 233 + $count); // Adjust for {Bilangan_Load_Cell}
                            $pdf->Write(0, $loadcells[$i]['loadCellCapacity']);

                            $pdf->SetXY(130, 233 + $count); // Adjust for {Bilangan_Load_Cell}
                            $pdf->Write(0, $loadcells[$i]['loadCellSerial']);

                            $count += 6;
                        }
                    }else if ($pageNo == 2){
                        $capacity = $res['capacity'];
                        $capacityQuery = "SELECT * FROM capacity WHERE id = $capacity";
                        $capacityDetail = mysqli_query($db, $capacityQuery);
                        $capacityRow = mysqli_fetch_assoc($capacityDetail);

                        if ($capacityRow['range_type'] == 'SINGLE'){
                            if (($capacityRow['capacity'] == "10000" && $capacityRow['units'] == "2" || $capacityRow['capacity'] == "10" && $capacityRow['units'] == "1") && $capacityRow['division'] == '10' && $capacityRow['division_unit'] == '2'){
                                $pdf->Image($tickImage, 78.159, 40.865, 6);
                            }
                            elseif (($capacityRow['capacity'] == "20000" && $capacityRow['units'] == "2" || $capacityRow['capacity'] == "20" && $capacityRow['units'] == "1") && $capacityRow['division'] == '10' && $capacityRow['division_unit'] == '2'){
                                $pdf->Image($tickImage, 78.159, 45.865, 6);
                            }
                            elseif (($capacityRow['capacity'] == "30000" && $capacityRow['units'] == "2" || $capacityRow['capacity'] == "30" && $capacityRow['units'] == "1") && $capacityRow['division'] == '10' && $capacityRow['division_unit'] == '2'){
                                $pdf->Image($tickImage, 78.159, 50.865, 6);
                            }
                            elseif(($capacityRow['capacity'] == "40000" && $capacityRow['units'] == "2" || $capacityRow['capacity'] == "40" && $capacityRow['units'] == "1") && $capacityRow['division'] == '10' && $capacityRow['division_unit'] == '2'){
                                $pdf->Image($tickImage, 78.159, 56.865, 6);
                            }
                            elseif(($capacityRow['capacity'] == "40000" && $capacityRow['units'] == "2" || $capacityRow['capacity'] == "40" && $capacityRow['units'] == "1") && $capacityRow['division'] == '20' && $capacityRow['division_unit'] == '2'){
                                $pdf->Image($tickImage, 78.159, 61.865, 6);
                            }
                            elseif(($capacityRow['capacity'] == "50000" && $capacityRow['units'] == "2" || $capacityRow['capacity'] == "50" && $capacityRow['units'] == "1") && $capacityRow['division'] == '10' && $capacityRow['division_unit'] == '2'){
                                $pdf->Image($tickImage, 78.159, 66.865, 6);
                            }
                            elseif(($capacityRow['capacity'] == "50000" && $capacityRow['units'] == "2" || $capacityRow['capacity'] == "50" && $capacityRow['units'] == "1") && $capacityRow['division'] == '20' && $capacityRow['division_unit'] == '2'){
                                $pdf->Image($tickImage, 78.159, 71.865, 6);
                            }
                            elseif(($capacityRow['capacity'] == "60000" && $capacityRow['units'] == "2" || $capacityRow['capacity'] == "60" && $capacityRow['units'] == "1") && $capacityRow['division'] == '10' && $capacityRow['division_unit'] == '2'){
                                $pdf->Image($tickImage, 78.159, 77.865, 6);
                            }
                            elseif(($capacityRow['capacity'] == "60000" && $capacityRow['units'] == "2" || $capacityRow['capacity'] == "60" && $capacityRow['units'] == "1") && $capacityRow['division'] == '20' && $capacityRow['division_unit'] == '2'){
                                $pdf->Image($tickImage, 78.159, 82.865, 6);
                            }
                            elseif(($capacityRow['capacity'] == "70000" && $capacityRow['units'] == "2" || $capacityRow['capacity'] == "70" && $capacityRow['units'] == "1") && $capacityRow['division'] == '20' && $capacityRow['division_unit'] == '2'){
                                $pdf->Image($tickImage, 78.159, 87.865, 6);
                            }
                            elseif(($capacityRow['capacity'] == "70000" && $capacityRow['units'] == "2" || $capacityRow['capacity'] == "70" && $capacityRow['units'] == "1") && $capacityRow['division'] == '50' && $capacityRow['division_unit'] == '2'){
                                $pdf->Image($tickImage, 78.159, 93.865, 6);
                            }
                            elseif(($capacityRow['capacity'] == "80000" && $capacityRow['units'] == "2" || $capacityRow['capacity'] == "80" && $capacityRow['units'] == "1") && $capacityRow['division'] == '20' && $capacityRow['division_unit'] == '2'){
                                $pdf->Image($tickImage, 78.159, 98.865, 6);
                            }
                            elseif(($capacityRow['capacity'] == "80000" && $capacityRow['units'] == "2" || $capacityRow['capacity'] == "80" && $capacityRow['units'] == "1") && $capacityRow['division'] == '50' && $capacityRow['division_unit'] == '2'){
                                $pdf->Image($tickImage, 78.159, 103.865, 6);
                            }
                            elseif(($capacityRow['capacity'] == "90000" && $capacityRow['units'] == "2" || $capacityRow['capacity'] == "90" && $capacityRow['units'] == "1") && $capacityRow['division'] == '20' && $capacityRow['division_unit'] == '2'){
                                $pdf->Image($tickImage, 78.159, 108.865, 6);
                            }
                            elseif(($capacityRow['capacity'] == "90000" && $capacityRow['units'] == "2" || $capacityRow['capacity'] == "90" && $capacityRow['units'] == "1") && $capacityRow['division'] == '50' && $capacityRow['division_unit'] == '2'){
                                $pdf->Image($tickImage, 78.159, 113.865, 6);
                            }
                            elseif(($capacityRow['capacity'] == "100000" && $capacityRow['units'] == "2" || $capacityRow['capacity'] == "100" && $capacityRow['units'] == "1") && $capacityRow['division'] == '20' && $capacityRow['division_unit'] == '2'){
                                $pdf->Image($tickImage, 78.159, 118.865, 6);
                            }
                            elseif(($capacityRow['capacity'] == "100000" && $capacityRow['units'] == "2" || $capacityRow['capacity'] == "100" && $capacityRow['units'] == "1") && $capacityRow['division'] == '50' && $capacityRow['division_unit'] == '2'){
                                $pdf->Image($tickImage, 78.159, 124.865, 6);
                            }
                            elseif(($capacityRow['capacity'] == "110000" && $capacityRow['units'] == "2" || $capacityRow['capacity'] == "110" && $capacityRow['units'] == "1") && $capacityRow['division'] == '20' && $capacityRow['division_unit'] == '2'){
                                $pdf->Image($tickImage, 78.159, 129.865, 6);
                            }
                            elseif(($capacityRow['capacity'] == "110000" && $capacityRow['units'] == "2" || $capacityRow['capacity'] == "110" && $capacityRow['units'] == "1") && $capacityRow['division'] == '50' && $capacityRow['division_unit'] == '2'){
                                $pdf->Image($tickImage, 78.159, 134.865, 6);
                            }
                            elseif(($capacityRow['capacity'] == "120000" && $capacityRow['units'] == "2" || $capacityRow['capacity'] == "120" && $capacityRow['units'] == "1") && $capacityRow['division'] == '20' && $capacityRow['division_unit'] == '2'){
                                $pdf->Image($tickImage, 78.159, 139.865, 6);
                            }
                            elseif(($capacityRow['capacity'] == "120000" && $capacityRow['units'] == "2" || $capacityRow['capacity'] == "120" && $capacityRow['units'] == "1") && $capacityRow['division'] == '50' && $capacityRow['division_unit'] == '2'){
                                $pdf->Image($tickImage, 78.159, 144.865, 6);
                            }
                            else{
                                $pdf->SetFont('Helvetica', '', 10);
                                // Capacity
                                $pdf->SetXY(28, 159);
                                $pdf->Write(0, $capacityRow['capacity']. ' ' . searchUnitNameById($capacityRow['units'], $db));

                                // Division
                                $pdf->SetXY(54, 159);
                                $pdf->Write(0, $capacityRow['division']. ' ' . searchUnitNameById($capacityRow['division_unit'], $db));

                                $pdf->Image($tickImage, 78, 156, 6);

                            }
                        }else{
                            if ($capacityRow['capacity'] == "20" && $capacityRow['units'] == "1" && $capacityRow['division'] == '10' && $capacityRow['division_unit'] == '2' && $capacityRow['capacity2'] == "40" && $capacityRow['units2'] == "1" && $capacityRow['division2'] == '20' && $capacityRow['division_unit2'] == '2'){
                                $pdf->Image($tickImage, 178.159, 40.865, 6);
                            }
                            elseif($capacityRow['capacity'] == "30" && $capacityRow['units'] == "1" && $capacityRow['division'] == '10' && $capacityRow['division_unit'] == '2' && $capacityRow['capacity2'] == "60" && $capacityRow['units2'] == "1" && $capacityRow['division2'] == '20' && $capacityRow['division_unit2'] == '2'){
                                $pdf->Image($tickImage, 178.159, 45.865, 6);
                            }
                            elseif($capacityRow['capacity'] == "40" && $capacityRow['units'] == "1" && $capacityRow['division'] == '10' && $capacityRow['division_unit'] == '2' && $capacityRow['capacity2'] == "80" && $capacityRow['units2'] == "1" && $capacityRow['division2'] == '20' && $capacityRow['division_unit2'] == '2'){
                                $pdf->Image($tickImage, 178.159, 50.865, 6);
                            }
                            elseif($capacityRow['capacity'] == "40" && $capacityRow['units'] == "1" && $capacityRow['division'] == '20' && $capacityRow['division_unit'] == '2' && $capacityRow['capacity2'] == "80" && $capacityRow['units2'] == "1" && $capacityRow['division2'] == '50' && $capacityRow['division_unit2'] == '2'){
                                $pdf->Image($tickImage, 178.159, 56.865, 6);
                            }
                            elseif($capacityRow['capacity'] == "50" && $capacityRow['units'] == "1" && $capacityRow['division'] == '10' && $capacityRow['division_unit'] == '2' && $capacityRow['capacity2'] == "100" && $capacityRow['units2'] == "1" && $capacityRow['division2'] == '20' && $capacityRow['division_unit2'] == '2'){
                                $pdf->Image($tickImage, 178.159, 61.865, 6);
                            }
                            elseif($capacityRow['capacity'] == "50" && $capacityRow['units'] == "1" && $capacityRow['division'] == '20' && $capacityRow['division_unit'] == '2' && $capacityRow['capacity2'] == "100" && $capacityRow['units2'] == "1" && $capacityRow['division2'] == '50' && $capacityRow['division_unit2'] == '2'){
                                $pdf->Image($tickImage, 178.159, 66.865, 6);
                            }
                            elseif($capacityRow['capacity'] == "60" && $capacityRow['units'] == "1" && $capacityRow['division'] == '10' && $capacityRow['division_unit'] == '2' && $capacityRow['capacity2'] == "120" && $capacityRow['units2'] == "1" && $capacityRow['division2'] == '20' && $capacityRow['division_unit2'] == '2'){
                                $pdf->Image($tickImage, 178.159, 71.865, 6);
                            }
                            elseif($capacityRow['capacity'] == "60" && $capacityRow['units'] == "1" && $capacityRow['division'] == '20' && $capacityRow['division_unit'] == '2' && $capacityRow['capacity2'] == "120" && $capacityRow['units2'] == "1" && $capacityRow['division2'] == '50' && $capacityRow['division_unit2'] == '2'){
                                $pdf->Image($tickImage, 178.159, 77.865, 6);
                            }
                        }

                        if (isset($companySignature) && $companySignature!=null && $companySignature!=""){
                            $pdf->Image($companySignature, 38, 200, 35);  // Adjust for company signature
                        }
                    }
                }
            }
        }
        else{
            echo json_encode(
                array(
                    "status"=> "failed", 
                    "message"=> "Failed to get the data"
                )
            ); 
        }

        $select_stmt->close();
        $pdf->Output('D', "filled_metrology_".$_GET['file']."_form.pdf");
    }
    else if($file == 'ATK' && $validator == 'DE METROLOGY'){
        $fillFile = $deFormPrefix.'ATK.pdf';
        $pdf = new PDFWithEllipse();
        $pageCount = $pdf->setSourceFile($fillFile);

        $select_stmt = $db->prepare("SELECT * FROM stamping, stamping_ext WHERE stamping.id = stamping_ext.stamp_id AND stamping.id = '".$_GET['userID']."'");

        // Check if the statement is prepared successfully
        if ($select_stmt) {
            // Bind variables to the prepared statement
            $select_stmt->execute();
            $result = $select_stmt->get_result();
            $message = '';
            
            if ($res = $result->fetch_assoc()) {
                $loadcells = json_decode($res['load_cells_info'], true);

                # HQ Address
                $customer = $res['customers'];
                $customerQuery = "SELECT * FROM customers WHERE id = $customer";
                $customerDetail = mysqli_query($db, $customerQuery);
                $customerRow = mysqli_fetch_assoc($customerDetail);

                $hqAddress1 = null;
                $hqAddress2 = null;
                $hqAddress3 = null;
                $hqAddress4 = null;
                $hqAddress5 = null;

                if(!empty($customerRow)){
                    $hqAddress1 = $customerRow['customer_address'];
                    $hqAddress2 = $customerRow['address2'];
                    $hqAddress3 = $customerRow['address3'];
                    $hqAddress4 = $customerRow['address4'];
                    $hqAddress5 = $customerRow['address5'];
                }

                $branch = null;
                $address1 = null;
                $address2 = null;
                $address3 = null;
                $address4 = null;
                $address5 = null;
                $pic = null;
                $pic_phone = null;

                if($res['branch'] != null && $res['branch'] != ''){
                    $branch = $res['branch'];
                    $branchQuery = "SELECT * FROM branches WHERE id = $branch";
                    $branchDetail = mysqli_query($db, $branchQuery);
                    $branchRow = mysqli_fetch_assoc($branchDetail);
                    
                    if(!empty($branchRow)){
                        $address1 = $branchRow['address'];
                        $address2 = $branchRow['address2'];
                        $address3 = $branchRow['address3'];
                        $address4 = $branchRow['address4'];
                        $address5 = $branchRow['address5'];
                        $pic = $branchRow['pic'];
                        $pic_phone = $branchRow['pic_contact'];
                    }
                }

                if ($status == 'Complete'){
                    $actualPrintDate = date("d/m/Y", strtotime($res['stamping_date']));
                }
                
                for ($pageNo = 1; $pageNo <= $pageCount; $pageNo++) {
                    $templateId = $pdf->importPage($pageNo);
                    $pdf->AddPage();
                    $pdf->useTemplate($templateId);
                
                    // Fill in the fields for the current page
                    $pdf->SetFont('Helvetica', '', 10);
                    
                    // Example field placements for each page (you'll adjust these according to your PDF)
                    if ($pageNo == 1) {
                        // Fill in the fields at the appropriate positions
                        $pdf->SetFont('', 'B', 10); // B stands for Bold
                        $pdf->SetXY(20, 68); // Adjust these coordinates for each field
                        $pdf->Write(0, searchCustNameById($res['customers'], $db)); // {Address1}
                        $pdf->SetFont('', '', 10); // B stands for Bold

                        $pdf->SetXY(20, 75); // Adjust for {Address2}
                        $pdf->Write(0, $hqAddress1.' '.$hqAddress2);

                        $pdf->SetXY(20, 82); // Adjust for {Address2}
                        $pdf->Write(0, $hqAddress3.' '.$hqAddress4);

                        $pdf->SetXY(20, 90); // Adjust for {Address2}
                        $pdf->Write(0, $hqAddress5);

                        $pdf->SetXY(20, 105); // Adjust for {Stamping_Address1}
                        $pdf->Write(0, $address1.' '.$address2);

                        $pdf->SetXY(20, 112); // Adjust for {Stamping_Address2}
                        $pdf->Write(0, $address3.' '.$address4);

                        $pdf->SetXY(20, 119); // Adjust for {Stamping_Address2}
                        $pdf->Write(0, $address5);

                        $pdf->SetXY(65, 139); // Adjust for {Company_Name}
                        $pdf->Write(0, $compname);

                        $pdf->SetXY(45, 144); // Adjust for {No_Lesen}
                        $pdf->Write(0, $compcert);

                        $pdf->SetXY(60, 149.5); // Adjust for {Tarikh_Tamat_Lesen}
                        $pdf->Write(0, $compexp);

                        $pdf->SetXY(58, 154.5); // Adjust for {Nama_Wakil_Pembaik}
                        $pdf->Write(0, searchStaffNameById($res['assignTo'], $db));

                        $pdf->SetXY(38, 160); // Adjust for {No_KP}
                        $pdf->Write(0, searchStaffICById($res['assignTo'], $db));

                        $pdf->SetXY(60, 180); // Adjust for {Penentusahan_Baru}
                        $pdf->Write(0, $res['penentusan_baru']);

                        $pdf->SetXY(64, 186); // Adjust for {Penentusahan_Semula}
                        $pdf->Write(0, $res['penentusan_semula']);

                        if($res['kelulusan_mspk'] == 'YES'){
                            $pdf->Image($tickImage, 35, 214, 6);
                        }
                        else{
                            $pdf->Image($tickImage, 35, 220, 6);
                        }

                        $pdf->SetXY(95, 217.5); // Adjust for {NoKelulusan_MSPK}
                        $pdf->Write(0, $res['no_kelulusan']);

                        $pdf->SetXY(66, 244); // Adjust for {Pembuat_Negara_Asal}
                        $pdf->Write(0, searchCountryById($res['make_in'], $db));

                        $pdf->SetXY(40, 249); // Adjust for {Jenama}
                        $pdf->Write(0, searchBrandNameById($res['brand'], $db));

                        $pdf->SetXY(36, 254.5); // Adjust for {Model#1}
                        $pdf->Write(0, searchModelNameById($res['model'], $db));

                        $pdf->SetXY(40, 259.5); // Adjust for {No_Siri}
                        $pdf->Write(0, $res['serial_no']);
                    }
                    else if ($pageNo == 2){
                        $pdf->SetXY(66, 32); // Adjust for {Pembuat_Negara_Asal_2}
                        $pdf->Write(0, searchCountryById($res['platform_country'], $db));

                        $pdf->SetXY(66, 37); // Adjust for {Jenis_Steel_Concrete}
                        $pdf->Write(0, $res['platform_type']);

                        $pdf->SetXY(72, 42.5); // Adjust for {size}
                        $pdf->Write(0, searchSizeNameById($res['size'], $db));

                        if($res['jenis_pelantar'] == 'Pit'){
                            $pdf->Ellipse(53, 48, 4, 3, 'D', [200, 255, 200]);
                        }
                        else{
                            $pdf->Ellipse(64, 48, 7, 3, 'D', [200, 255, 200]);
                        }

                        $pdf->SetXY(53, 52.5); // Adjust for {lain-lain}
                        $pdf->Write(0, $res['other_info']);

                        $pdf->SetXY(68, 74); // Adjust for {Pembuat_Negara_Asal_3}
                        $pdf->Write(0, searchCountryById($res['load_cell_country'], $db));

                        $pdf->SetXY(60, 79); // Adjust for {Bilangan_Load_Cell}
                        $pdf->Write(0, $res['load_cell_no']);

                        $count = 0;
                        for($i=0; $i<count($loadcells); $i++){
                            $pdf->SetXY(37, 103 + $count); // Adjust for {Bilangan_Load_Cell}
                            $pdf->Write(0, $loadcells[$i]['loadCellBrand']);

                            $pdf->SetXY(77, 103 + $count); // Adjust for {Bilangan_Load_Cell}
                            $pdf->Write(0, $loadcells[$i]['loadCellModel']);

                            $pdf->SetXY(115, 103 + $count); // Adjust for {Bilangan_Load_Cell}
                            $pdf->Write(0, $loadcells[$i]['loadCellCapacity']);

                            $pdf->SetXY(153, 103 + $count); // Adjust for {Bilangan_Load_Cell}
                            $pdf->Write(0, $loadcells[$i]['loadCellSerial']);

                            $count += 10;
                        }
                    }
                    else if ($pageNo == 3){
                        $capacity = $res['capacity'];
                        $capacityQuery = "SELECT * FROM capacity WHERE id = $capacity";
                        $capacityDetail = mysqli_query($db, $capacityQuery);
                        $capacityRow = mysqli_fetch_assoc($capacityDetail);

                        if ($capacityRow['range_type'] == 'SINGLE'){
                            if (($capacityRow['capacity'] == "10000" && $capacityRow['units'] == "2" || $capacityRow['capacity'] == "10" && $capacityRow['units'] == "1") && $capacityRow['division'] == '10' && $capacityRow['division_unit'] == '2'){
                                $pdf->Image($tickImage, 82.159, 44.865, 6);
                            }
                            elseif (($capacityRow['capacity'] == "20000" && $capacityRow['units'] == "2" || $capacityRow['capacity'] == "20" && $capacityRow['units'] == "1") && $capacityRow['division'] == '10' && $capacityRow['division_unit'] == '2'){
                                $pdf->Image($tickImage, 82.159, 49.865, 6);
                            }
                            elseif (($capacityRow['capacity'] == "30000" && $capacityRow['units'] == "2" || $capacityRow['capacity'] == "30" && $capacityRow['units'] == "1") && $capacityRow['division'] == '10' && $capacityRow['division_unit'] == '2'){
                                $pdf->Image($tickImage, 82.159, 55.865, 6);
                            }
                            elseif(($capacityRow['capacity'] == "40000" && $capacityRow['units'] == "2" || $capacityRow['capacity'] == "40" && $capacityRow['units'] == "1") && $capacityRow['division'] == '10' && $capacityRow['division_unit'] == '2'){
                                $pdf->Image($tickImage, 82.159, 61.865, 6);
                            }
                            elseif(($capacityRow['capacity'] == "40000" && $capacityRow['units'] == "2" || $capacityRow['capacity'] == "40" && $capacityRow['units'] == "1") && $capacityRow['division'] == '20' && $capacityRow['division_unit'] == '2'){
                                $pdf->Image($tickImage, 82.159, 67.865, 6);
                            }
                            elseif(($capacityRow['capacity'] == "50000" && $capacityRow['units'] == "2" || $capacityRow['capacity'] == "50" && $capacityRow['units'] == "1") && $capacityRow['division'] == '10' && $capacityRow['division_unit'] == '2'){
                                $pdf->Image($tickImage, 82.159, 72.865, 6);
                            }
                            elseif(($capacityRow['capacity'] == "50000" && $capacityRow['units'] == "2" || $capacityRow['capacity'] == "50" && $capacityRow['units'] == "1") && $capacityRow['division'] == '20' && $capacityRow['division_unit'] == '2'){
                                $pdf->Image($tickImage, 82.159, 78.865, 6);
                            }
                            elseif(($capacityRow['capacity'] == "60000" && $capacityRow['units'] == "2" || $capacityRow['capacity'] == "60" && $capacityRow['units'] == "1") && $capacityRow['division'] == '10' && $capacityRow['division_unit'] == '2'){
                                $pdf->Image($tickImage, 82.159, 84.865, 6);
                            }
                            elseif(($capacityRow['capacity'] == "60000" && $capacityRow['units'] == "2" || $capacityRow['capacity'] == "60" && $capacityRow['units'] == "1") && $capacityRow['division'] == '20' && $capacityRow['division_unit'] == '2'){
                                $pdf->Image($tickImage, 82.159, 90.865, 6);
                            }
                            elseif(($capacityRow['capacity'] == "70000" && $capacityRow['units'] == "2" || $capacityRow['capacity'] == "70" && $capacityRow['units'] == "1") && $capacityRow['division'] == '20' && $capacityRow['division_unit'] == '2'){
                                $pdf->Image($tickImage, 82.159, 96.865, 6);
                            }
                            elseif(($capacityRow['capacity'] == "70000" && $capacityRow['units'] == "2" || $capacityRow['capacity'] == "70" && $capacityRow['units'] == "1") && $capacityRow['division'] == '50' && $capacityRow['division_unit'] == '2'){
                                $pdf->Image($tickImage, 82.159, 102.865, 6);
                            }
                            elseif(($capacityRow['capacity'] == "80000" && $capacityRow['units'] == "2" || $capacityRow['capacity'] == "80" && $capacityRow['units'] == "1") && $capacityRow['division'] == '20' && $capacityRow['division_unit'] == '2'){
                                $pdf->Image($tickImage, 82.159, 107.865, 6);
                            }
                            elseif(($capacityRow['capacity'] == "80000" && $capacityRow['units'] == "2" || $capacityRow['capacity'] == "80" && $capacityRow['units'] == "1") && $capacityRow['division'] == '50' && $capacityRow['division_unit'] == '2'){
                                $pdf->Image($tickImage, 82.159, 113.865, 6);
                            }
                            elseif(($capacityRow['capacity'] == "90000" && $capacityRow['units'] == "2" || $capacityRow['capacity'] == "90" && $capacityRow['units'] == "1") && $capacityRow['division'] == '20' && $capacityRow['division_unit'] == '2'){
                                $pdf->Image($tickImage, 82.159, 119.865, 6);
                            }
                            elseif(($capacityRow['capacity'] == "90000" && $capacityRow['units'] == "2" || $capacityRow['capacity'] == "90" && $capacityRow['units'] == "1") && $capacityRow['division'] == '50' && $capacityRow['division_unit'] == '2'){
                                $pdf->Image($tickImage, 82.159, 125.865, 6);
                            }
                            elseif(($capacityRow['capacity'] == "100000" && $capacityRow['units'] == "2" || $capacityRow['capacity'] == "100" && $capacityRow['units'] == "1") && $capacityRow['division'] == '20' && $capacityRow['division_unit'] == '2'){
                                $pdf->Image($tickImage, 82.159, 130.865, 6);
                            }
                            elseif(($capacityRow['capacity'] == "100000" && $capacityRow['units'] == "2" || $capacityRow['capacity'] == "100" && $capacityRow['units'] == "1") && $capacityRow['division'] == '50' && $capacityRow['division_unit'] == '2'){
                                $pdf->Image($tickImage, 82.159, 136.865, 6);
                            }
                            elseif(($capacityRow['capacity'] == "110000" && $capacityRow['units'] == "2" || $capacityRow['capacity'] == "110" && $capacityRow['units'] == "1") && $capacityRow['division'] == '20' && $capacityRow['division_unit'] == '2'){
                                $pdf->Image($tickImage, 82.159, 142.865, 6);
                            }
                            elseif(($capacityRow['capacity'] == "110000" && $capacityRow['units'] == "2" || $capacityRow['capacity'] == "110" && $capacityRow['units'] == "1") && $capacityRow['division'] == '50' && $capacityRow['division_unit'] == '2'){
                                $pdf->Image($tickImage, 82.159, 148.865, 6);
                            }
                            elseif(($capacityRow['capacity'] == "120000" && $capacityRow['units'] == "2" || $capacityRow['capacity'] == "120" && $capacityRow['units'] == "1") && $capacityRow['division'] == '20' && $capacityRow['division_unit'] == '2'){
                                $pdf->Image($tickImage, 82.159, 153.865, 6);
                            }
                            elseif(($capacityRow['capacity'] == "120000" && $capacityRow['units'] == "2" || $capacityRow['capacity'] == "120" && $capacityRow['units'] == "1") && $capacityRow['division'] == '50' && $capacityRow['division_unit'] == '2'){
                                $pdf->Image($tickImage, 82.159, 159.865, 6);
                            }
                            else{
                                $pdf->SetFont('Helvetica', '', 10);
                                // Capacity
                                $pdf->SetXY(28, 175);
                                $pdf->Write(0, $capacityRow['capacity']. ' ' . searchUnitNameById($capacityRow['units'], $db));

                                // Division
                                $pdf->SetXY(60, 175);
                                $pdf->Write(0, $capacityRow['division']. ' ' . searchUnitNameById($capacityRow['division_unit'], $db));

                                $pdf->Image($tickImage, 82, 171, 6);

                            }
                        }else{
                            if ($capacityRow['capacity'] == "20" && $capacityRow['units'] == "1" && $capacityRow['division'] == '10' && $capacityRow['division_unit'] == '2' && $capacityRow['capacity2'] == "40" && $capacityRow['units2'] == "1" && $capacityRow['division2'] == '20' && $capacityRow['division_unit2'] == '2'){
                                $pdf->Image($tickImage, 178.159, 44.865, 6);
                            }
                            elseif($capacityRow['capacity'] == "30" && $capacityRow['units'] == "1" && $capacityRow['division'] == '10' && $capacityRow['division_unit'] == '2' && $capacityRow['capacity2'] == "60" && $capacityRow['units2'] == "1" && $capacityRow['division2'] == '20' && $capacityRow['division_unit2'] == '2'){
                                $pdf->Image($tickImage, 178.159, 50.865, 6);
                            }
                            elseif($capacityRow['capacity'] == "40" && $capacityRow['units'] == "1" && $capacityRow['division'] == '10' && $capacityRow['division_unit'] == '2' && $capacityRow['capacity2'] == "80" && $capacityRow['units2'] == "1" && $capacityRow['division2'] == '20' && $capacityRow['division_unit2'] == '2'){
                                $pdf->Image($tickImage, 178.159, 55.865, 6);
                            }
                            elseif($capacityRow['capacity'] == "40" && $capacityRow['units'] == "1" && $capacityRow['division'] == '20' && $capacityRow['division_unit'] == '2' && $capacityRow['capacity2'] == "80" && $capacityRow['units2'] == "1" && $capacityRow['division2'] == '50' && $capacityRow['division_unit2'] == '2'){
                                $pdf->Image($tickImage, 178.159, 61.865, 6);
                            }
                            elseif($capacityRow['capacity'] == "50" && $capacityRow['units'] == "1" && $capacityRow['division'] == '10' && $capacityRow['division_unit'] == '2' && $capacityRow['capacity2'] == "100" && $capacityRow['units2'] == "1" && $capacityRow['division2'] == '20' && $capacityRow['division_unit2'] == '2'){
                                $pdf->Image($tickImage, 178.159, 67.865, 6);
                            }
                            elseif($capacityRow['capacity'] == "50" && $capacityRow['units'] == "1" && $capacityRow['division'] == '20' && $capacityRow['division_unit'] == '2' && $capacityRow['capacity2'] == "100" && $capacityRow['units2'] == "1" && $capacityRow['division2'] == '50' && $capacityRow['division_unit2'] == '2'){
                                $pdf->Image($tickImage, 178.159, 72.865, 6);
                            }
                            elseif($capacityRow['capacity'] == "60" && $capacityRow['units'] == "1" && $capacityRow['division'] == '10' && $capacityRow['division_unit'] == '2' && $capacityRow['capacity2'] == "120" && $capacityRow['units2'] == "1" && $capacityRow['division2'] == '20' && $capacityRow['division_unit2'] == '2'){
                                $pdf->Image($tickImage, 178.159, 78.865, 6);
                            }
                            elseif($capacityRow['capacity'] == "60" && $capacityRow['units'] == "1" && $capacityRow['division'] == '20' && $capacityRow['division_unit'] == '2' && $capacityRow['capacity2'] == "120" && $capacityRow['units2'] == "1" && $capacityRow['division2'] == '50' && $capacityRow['division_unit2'] == '2'){
                                $pdf->Image($tickImage, 178.159, 84.865, 6);
                            }
                        }

                        if (isset($companySignature) && $companySignature!=null && $companySignature!=""){
                            $pdf->Image($companySignature, 27, 215, 40);  // Adjust for company signature
                        }
                    }
                }
            }
        }
        else{
            echo json_encode(
                array(
                    "status"=> "failed", 
                    "message"=> "Failed to get the data"
                )
            ); 
        }

        $select_stmt->close();
        $pdf->Output('D', "filled_".$deFormName."_".$_GET['file']."_form.pdf");
    }
    else if($file == 'ATP (MOTORCAR)' && $validator == 'METROLOGY'){
        $fillFile = 'forms/Metrology/ATP_MOTOCAR_FORM.pdf';

        $pdf = new PDFWithEllipse();
        $pageCount = $pdf->setSourceFile($fillFile);

        $select_stmt = $db->prepare("SELECT * FROM stamping A LEFT JOIN stamping_ext B ON A.id = B.stamp_id WHERE A.id = ?");
        // Check if the statement is prepared successfully
        if ($select_stmt) {
            // Bind variables to the prepared statement
            $select_stmt->bind_param('s', $id); // 'i' indicates the type of $id (integer)
            $select_stmt->execute();
            $result = $select_stmt->get_result();
            $message = '';

            if ($res = $result->fetch_assoc()) {
                $nilais = json_decode($res['nilais'], true);
                $branch = null;
                $address1 = null;
                $address2 = null;
                $address3 = null;
                $address4 = null;
                $address5 = null;
                $pic = null;
                $pic_phone = null;

                if($res['branch'] != null && $res['branch'] != ''){
                    $branch = $res['branch'];
                    $branchQuery = "SELECT * FROM branches WHERE id = $branch";
                    $branchDetail = mysqli_query($db, $branchQuery);
                    $branchRow = mysqli_fetch_assoc($branchDetail);
                    
                    if(!empty($branchRow)){
                        $address1 = $branchRow['address'];
                        $address2 = $branchRow['address2'];
                        $address3 = $branchRow['address3'];
                        $address4 = $branchRow['address4'];
                        $address5 = $branchRow['address5'];
                        $pic = $branchRow['pic'];
                        $pic_phone = $branchRow['pic_contact'];
                    }
                }

                $capacityValue = null;
                $capacityDivision = null;
                $capacity = $res['capacity'];
                if($capacity != null && $capacity != ''){
                    $capacityQuery = "SELECT * FROM capacity WHERE id = $capacity";
                    $capacityDetail = mysqli_query($db, $capacityQuery);
                    $capacityRow = mysqli_fetch_assoc($capacityDetail);

                    if(!empty($capacityRow)){
                        $capacityValue = $capacityRow['capacity'] . searchUnitNameById($capacityRow['units'], $db);
                        $capacityDivision = $capacityRow['division'] . searchUnitNameById($capacityRow['division_unit'], $db);
                    }
                }

                if ($status == 'Complete'){
                    $actualPrintDate = date("d/m/Y", strtotime($res['stamping_date']));
                }

                for ($pageNo = 1; $pageNo <= $pageCount; $pageNo++) {
                    $templateId = $pdf->importPage($pageNo);
                    $size = $pdf->getTemplateSize($templateId);
                    $pdf->AddPage($size['orientation'], [$size['width'], $size['height']]);
                    $pdf->useTemplate($templateId);
                
                    // Fill in the fields for the current page
                    $pdf->SetFont('Arial', '', 10);
                    
                    // Example field placements for each page (you'll adjust these according to your PDF)
                    if ($pageNo == 1) {
                        // Fill in the fields at the appropriate positions
                        $pdf->SetXY(60, 50); 
                        $pdf->Write(0, $actualPrintDate); 

                        $pdf->Image($tickImage, 58.526, 67.865, 6);  // Adjust for Perdagangan

                        $pdf->SetXY(125.704, 60.5-1); // Adjust for Jenama
                        $pdf->Write(0, searchBrandNameById($res['brand'], $db)); 

                        $pdf->SetXY(140.704, 67.5); // Adjust for nama pembuat
                        $pdf->Write(0, searchCountryNameById($res['make_in'], $db)); 

                        $pdf->SetXY(129.942 , 76.5); // Adjust for {Model}
                        $pdf->Write(0, searchModelNameById($res['model'], $db));

                        $pdf->SetXY(123, 85.5); // Adjust for {No_Siri}
                        $pdf->Write(0, $res['serial_no']);

                        $pdf->SetXY(130.5, 93.5); // Adjust for {Had_Terima}
                        $pdf->Write(0, $capacityValue);

                        $pdf->SetFillColor(255, 255, 255);  // cover up unneccesary text
                        $pdf->Rect(183.872, 93.5, 5, 5, 'F'); 

                        $pdf->SetXY(147.5, 102.5); // Adjust for {Had_Terima_Steelyard}
                        $pdf->Write(0, $res['steelyard']);

                        $pdf->SetXY(133.5, 111); // Adjust for {Senggatan}
                        $pdf->Write(0, $capacityDivision);

                        $pdf->SetFillColor(255, 255, 255);  // cover up unneccesary text
                        $pdf->Rect(182.872, 110.570, 5, 5, 'F'); 

                        $pdf->SetXY(147.5, 120); // Adjust for {Had_Terima_Steelyard}
                        $pdf->Write(0, $res['bilangan_kaunterpois']);

                        $pdf->SetXY(120.5, 137); // Adjust for {nilai_1}
                        $pdf->Write(0, $nilais[0]['nilai']);

                        $pdf->SetXY(120.5, 142); // Adjust for {nilai_2}
                        $pdf->Write(0, $nilais[1]['nilai']);

                        $pdf->SetXY(120.5, 147.5); // Adjust for {nilai_3}
                        $pdf->Write(0, $nilais[2]['nilai']);

                        $pdf->SetXY(120.5, 155); // Adjust for {nilai_4}
                        $pdf->Write(0, $nilais[3]['nilai']);

                        $pdf->SetXY(120.5, 162.5); // Adjust for {nilai_5}
                        $pdf->Write(0, $nilais[4]['nilai']);

                        $pdf->SetXY(120.5, 171); // Adjust for {nilai_6}
                        $pdf->Write(0, $nilais[5]['nilai']);

                        $pdf->SetFont('Arial', 'B', 10);
                        $pdf->SetXY(20.648, 98); // Adjust for Customer Name
                        $pdf->Write(0, searchCustNameById($res['customers'], $db));
                        $pdf->SetFont('Arial', '', 10);

                        $pdf->SetXY(20.648, 107.133); // Adjust for {3. Alamat Pemilik Address 1}
                        $pdf->Write(0, $address1);

                        $pdf->SetXY(20.648, 114.188+1); // Adjust for {3. Alamat Pemilik Address 2}
                        $pdf->Write(0, $address2);
                        
                        $pdf->SetXY(20.648, 124); // Adjust for {3. Alamat Pemilik Address 3}
                        $pdf->Write(0, $address3);
                        
                        $pdf->SetXY(20.648, 130); // Adjust for {3. Alamat Pemilik Address 4}
                        $pdf->Write(0, $address4);

                        $pdf->SetXY(20.648, 135); // Adjust for {3. Alamat Pemilik Address 5}
                        $pdf->Write(0, $address5);
                        
                        $pdf->SetXY(20.648, 146); // Adjust for {company name}
                        $pdf->Write(0, $compname);

                        $pdf->SetXY(20.648, 163); // Adjust for {No_Lesen}
                        $pdf->Write(0, $compcert);

                        $pdf->SetXY(20.648, 188.570); // Adjust for {No_Daftar_Syarikat}
                        $pdf->Write(0, $noDaftarSyarikat);

                        # Adjust for {Keadaan Alat}
                        if ($res['stamping_type'] == 'NEW'){
                            $pdf->Image($tickImage, 148.141, 178.637, 6);
                        }elseif ($res['stamping_type'] == 'RENEWAL'){
                            $pdf->Image($tickImage, 175.141, 178.637, 6);
                        }

                        if (isset($companySignature) && $companySignature!=null && $companySignature!=""){
                            $pdf->Image($companySignature, 33, 200, 35);  // Adjust for company signature
                        }

                        if ($res['stamping_type'] == 'RENEWAL'){
                            $pdf->SetXY(124.141 , 205.637); // Adjust for {tarikh}
                            if (!empty($res['last_year_stamping_date'])){
                                $pdf->Write(0, date("d/m/Y", strtotime($res['last_year_stamping_date']))); 
                            } 

                            $pdf->SetXY(130.141 , 214.637); // Adjust for {Cawangan}
                            $pdf->Write(0, searchStateNameById($res['cawangan'], $db));
    
                            $pdf->SetXY(143.141 , 222.637); // Adjust for {no_penentusahan}
                            $pdf->Write(0, $res['no_daftar_lama']);
                        }
                    }
                }

            }
        }
        else{
            echo json_encode(
                array(
                    "status"=> "failed", 
                    "message"=> "Failed to get the data"
                )
            ); 
        }

        $select_stmt->close();
        $pdf->Output('D', "filled_metrology_".$_GET['file']."_form.pdf");
    }
    else if($file == 'ATP (MOTORCAR)' && $validator == 'DE METROLOGY'){
        $fillFile = $deFormPrefix.'ATP_MOTOCAR.pdf';

        $pdf = new PDFWithEllipse();
        $pageCount = $pdf->setSourceFile($fillFile);

        $select_stmt = $db->prepare("SELECT * FROM stamping A LEFT JOIN stamping_ext B ON A.id = B.stamp_id WHERE A.id = ?");
        // Check if the statement is prepared successfully
        if ($select_stmt) {
            // Bind variables to the prepared statement
            $select_stmt->bind_param('s', $id); // 'i' indicates the type of $id (integer)
            $select_stmt->execute();
            $result = $select_stmt->get_result();
            $message = '';

            if ($res = $result->fetch_assoc()) {
                $nilais = json_decode($res['nilais'], true);
                $branch = null;
                $address1 = null;
                $address2 = null;
                $address3 = null;
                $address4 = null;
                $address5 = null;
                $pic = null;
                $pic_phone = null;

                if($res['branch'] != null && $res['branch'] != ''){
                    $branch = $res['branch'];
                    $branchQuery = "SELECT * FROM branches WHERE id = $branch";
                    $branchDetail = mysqli_query($db, $branchQuery);
                    $branchRow = mysqli_fetch_assoc($branchDetail);
                    
                    if(!empty($branchRow)){
                        $address1 = $branchRow['address'];
                        $address2 = $branchRow['address2'];
                        $address3 = $branchRow['address3'];
                        $address4 = $branchRow['address4'];
                        $address5 = $branchRow['address5'];
                        $pic = $branchRow['pic'];
                        $pic_phone = $branchRow['pic_contact'];
                    }
                }

                $capacityValue = null;
                $capacityDivision = null;
                $capacity = $res['capacity'];
                if($capacity != null && $capacity != ''){
                    $capacityQuery = "SELECT * FROM capacity WHERE id = $capacity";
                    $capacityDetail = mysqli_query($db, $capacityQuery);
                    $capacityRow = mysqli_fetch_assoc($capacityDetail);

                    if(!empty($capacityRow)){
                        $capacityValue = $capacityRow['capacity'] . searchUnitNameById($capacityRow['units'], $db);
                        $capacityDivision = $capacityRow['division'] . searchUnitNameById($capacityRow['division_unit'], $db);
                    }
                }

                if ($status == 'Complete'){
                    $actualPrintDate = date("d/m/Y", strtotime($res['stamping_date']));
                }

                for ($pageNo = 1; $pageNo <= $pageCount; $pageNo++) {
                    $templateId = $pdf->importPage($pageNo);
                    $size = $pdf->getTemplateSize($templateId);
                    $pdf->AddPage($size['orientation'], [$size['width'], $size['height']]);
                    $pdf->useTemplate($templateId);
                
                    // Fill in the fields for the current page
                    $pdf->SetFont('Arial', '', 10);
                    
                    // Example field placements for each page (you'll adjust these according to your PDF)
                    if ($pageNo == 1) {
                        // Fill in the fields at the appropriate positions
                        $pdf->SetXY(59.770, 42.535-2); 
                        $pdf->Write(0, $actualPrintDate); 

                        $pdf->Image($tickImage, 70.624, 58.236-2, 6); // Adjust for Kegunaan Alat

                        $pdf->SetXY(136.145, 51.377-2); // Adjust for Jenama
                        $pdf->Write(0, searchBrandNameById($res['brand'], $db)); 

                        $pdf->SetXY(148.035, 61.236-2); // Adjust for nama pembuat
                        $pdf->Write(0, searchCountryNameById($res['make_in'], $db)); 

                        $pdf->SetXY(139.574, 70.046-2); // Adjust for {Model}
                        $pdf->Write(0, searchModelNameById($res['model'], $db));

                        $pdf->SetXY(134.192, 79.905-2); // Adjust for {No_Siri}
                        $pdf->Write(0, $res['serial_no']);

                        $pdf->SetXY(142.035, 98.955-2); // Adjust for {Had_Terima}
                        $pdf->Write(0, $capacityValue);

                        $pdf->SetFillColor(255, 255, 255);  // cover up unneccesary text
                        $pdf->Rect(180.040, 98.955-2, 5, 5, 'F'); 

                        $pdf->SetXY(157.687, 109.718-2); // Adjust for {Had_Terima_Steelyard}
                        $pdf->Write(0, $res['steelyard']);

                        $pdf->SetXY(144.606, 118.513-2); // Adjust for {Senggatan}
                        $pdf->Write(0, $capacityDivision);

                        $pdf->SetFillColor(255, 255, 255);  // cover up unneccesary text
                        $pdf->Rect(181.659, 118.513-2, 5, 5, 'F'); 

                        $pdf->SetXY(156.894, 127.324-2); // Adjust for {Had_Terima_Steelyard}
                        $pdf->Write(0, $res['bilangan_kaunterpois']);

                        $pdf->SetXY(128.017, 143.119-2); // Adjust for {nilai_1}
                        $pdf->Write(0, $nilais[0]['nilai']);

                        $pdf->SetXY(128.017, 150.104-2); // Adjust for {nilai_2}
                        $pdf->Write(0, $nilais[1]['nilai']);

                        $pdf->SetXY(128.017, 157.089-2); // Adjust for {nilai_3}
                        $pdf->Write(0, $nilais[2]['nilai']);

                        $pdf->SetXY(128.017, 164.074-2); // Adjust for {nilai_4}
                        $pdf->Write(0, $nilais[3]['nilai']);

                        $pdf->SetXY(128.017, 171.059-2); // Adjust for {nilai_5}
                        $pdf->Write(0, $nilais[4]['nilai']);

                        $pdf->SetXY(128.017, 178.045-2); // Adjust for {nilai_6}
                        $pdf->Write(0, $nilais[5]['nilai']);

                        $pdf->SetFont('Arial', 'B', 10);
                        $pdf->SetXY(15.288, 86.255-2); // Adjust for Customer Name
                        $pdf->Write(0, searchCustNameById($res['customers'], $db));
                        $pdf->SetFont('Arial', '', 10);

                        $pdf->SetXY(15.288, 92.605-2); // Adjust for {3. Alamat Pemilik Address 1}
                        $pdf->Write(0, $address1);

                        $pdf->SetXY(15.288, 98.955-2); // Adjust for {3. Alamat Pemilik Address 2}
                        $pdf->Write(0, $address2);
                        
                        $pdf->SetXY(15.288, 105.305-2); // Adjust for {3. Alamat Pemilik Address 3 & 4}
                        $pdf->Write(0, $address3);

                        $pdf->SetXY(15.288, 110.305-2); // Adjust for {3. Alamat Pemilik Address 3 & 4}
                        $pdf->Write(0, $address4 . ' ' . $address5);

                        $pdf->SetXY(15.288, 122.926-2); // Adjust for {company name}
                        $pdf->Write(0, $compname);

                        $pdf->SetXY(15.288, 143.119-2); // Adjust for {No_Lesen}
                        $pdf->Write(0, $compcert);

                        $pdf->SetXY(15.288, 171.059-2); // Adjust for {No_Daftar_Syarikat}
                        $pdf->Write(0, $noDaftarSyarikat);

                        # Adjust for {Keadaan Alat}
                        if ($res['stamping_type'] == 'NEW'){
                            $pdf->Image($tickImage, 143.141, 193.637, 6);
                        }elseif ($res['stamping_type'] == 'RENEWAL'){
                            $pdf->Image($tickImage, 175.141, 193.015, 6);
                        }

                        if (isset($companySignature) && $companySignature!=null && $companySignature!=""){
                            $pdf->Image($companySignature, 26, 200, 36);  // Adjust for company signature
                        }

                        if ($res['stamping_type'] == 'RENEWAL'){
                            $pdf->SetXY(132.541, 216.431-2); // Adjust for {tarikh}
                            if (!empty($res['last_year_stamping_date'])){
                                $pdf->Write(0, date("d/m/Y", strtotime($res['last_year_stamping_date']))); 
                            } 

                            $pdf->SetXY(139.399, 225.241-2); // Adjust for {Cawangan}
                            $pdf->Write(0, searchStateNameById($res['cawangan'], $db));    

                            $pdf->SetXY(151.639, 234.052-2); // Adjust for {no_penentusahan}
                            $pdf->Write(0, $res['no_daftar_lama']);
                        }
                    }
                }

            }
        }
        else{
            echo json_encode(
                array(
                    "status"=> "failed", 
                    "message"=> "Failed to get the data"
                )
            ); 
        }

        $select_stmt->close();
        $pdf->Output('D', "filled_".$deFormName."_".$_GET['file']."_form.pdf");
    }
    else if($file == 'ATP-AUTO MACHINE' && $validator == 'METROLOGY'){
        $fillFile = 'forms/Metrology/ATP_FORM.pdf';

        $pdf = new PDFWithEllipse();
        $pageCount = $pdf->setSourceFile($fillFile);

        $select_stmt = $db->prepare("SELECT * FROM stamping A LEFT JOIN stamping_ext B ON A.id = B.stamp_id WHERE A.id = ?");
        // Check if the statement is prepared successfully
        if ($select_stmt) {
            // Bind variables to the prepared statement
            $select_stmt->bind_param('s', $id); // 'i' indicates the type of $id (integer)
            $select_stmt->execute();
            $result = $select_stmt->get_result();
            $message = '';

            if ($res = $result->fetch_assoc()) {
                $branch = null;
                $address1 = null;
                $address2 = null;
                $address3 = null;
                $address4 = null;
                $address5 = null;
                $pic = null;
                $pic_phone = null;

                if($res['branch'] != null && $res['branch'] != ''){
                    $branch = $res['branch'];
                    $branchQuery = "SELECT * FROM branches WHERE id = $branch";
                    $branchDetail = mysqli_query($db, $branchQuery);
                    $branchRow = mysqli_fetch_assoc($branchDetail);
                    
                    if(!empty($branchRow)){
                        $address1 = $branchRow['address'];
                        $address2 = $branchRow['address2'];
                        $address3 = $branchRow['address3'];
                        $address4 = $branchRow['address4'];
                        $address5 = $branchRow['address5'];
                        $pic = $branchRow['pic'];
                        $pic_phone = $branchRow['pic_contact'];
                    }
                }

                $capacityValue = null;
                $capacityDivision = null;
                $capacity = $res['capacity'];
                if($capacity != null && $capacity != ''){
                    $capacityQuery = "SELECT * FROM capacity WHERE id = $capacity";
                    $capacityDetail = mysqli_query($db, $capacityQuery);
                    $capacityRow = mysqli_fetch_assoc($capacityDetail);

                    if(!empty($capacityRow)){
                        $capacityValue = $capacityRow['capacity'] . searchUnitNameById($capacityRow['units'], $db);
                        $capacityDivision = $capacityRow['division'] . searchUnitNameById($capacityRow['division_unit'], $db);
                    }
                }

                if ($status == 'Complete'){
                    $actualPrintDate = date("d/m/Y", strtotime($res['stamping_date']));
                }

                for ($pageNo = 1; $pageNo <= $pageCount; $pageNo++) {
                    $templateId = $pdf->importPage($pageNo);
                    $size = $pdf->getTemplateSize($templateId);
                    $pdf->AddPage($size['orientation'], [$size['width'], $size['height']]);
                    $pdf->useTemplate($templateId);
                
                    // Fill in the fields for the current page
                    $pdf->SetFont('Arial', '', 10);
                    
                    // Example field placements for each page (you'll adjust these according to your PDF)
                    if ($pageNo == 1) {
                        // Fill in the fields at the appropriate positions
                        $pdf->SetXY(55, 49); 
                        $pdf->Write(0, $actualPrintDate); 

                        $pdf->Image($tickImage, 73.526, 62.865, 6);  // Adjust for Perdagangan

                        $pdf->SetXY(115.704, 57.5); // Adjust for Jenama
                        $pdf->Write(0, searchBrandNameById($res['brand'], $db)); 

                        $pdf->SetXY(127.704, 65); // Adjust for nama pembuat
                        $pdf->Write(0, searchCountryNameById($res['make_in'], $db)); 

                        $pdf->SetFillColor(255, 255, 255);  // cover up unneccesary text
                        $pdf->Rect(14.648, 85, 70, 20, 'F');

                        $pdf->SetFont('Arial', 'B', 8);
                        $pdf->SetXY(14.648, 87.063); // Adjust for Customer Name
                        $pdf->Write(0, searchCustNameById($res['customers'], $db));
                        $pdf->SetFont('Arial', '', 8);

                        $pdf->SetXY(14.648, 91.133); // Adjust for {3. Alamat Pemilik Address 1}
                        $pdf->Write(0, $address1);

                        $pdf->SetXY(14.648, 96.188); // Adjust for {3. Alamat Pemilik Address 2}
                        $pdf->Write(0, $address2);
                        
                        $pdf->SetXY(14.648, 101.258); // Adjust for {3. Alamat Pemilik Address 3 & 4}
                        $pdf->Write(0, $address3);

                        $pdf->SetXY(14.648, 106.258); // Adjust for {3. Alamat Pemilik Address 3 & 4}
                        $pdf->Write(0, $address4 . ' ' . $address5);

                        $pdf->SetFont('Arial', '', 10);

                        $pdf->SetXY(120.872, 89.258); // Adjust for {Model}
                        $pdf->Write(0, searchModelNameById($res['model'], $db));

                        $pdf->SetFont('Arial', '', 8);
                        $pdf->SetXY(22.648, 118.570); // Adjust for {company name}
                        $pdf->Write(0, $compname);
                        $pdf->SetFont('Arial', '', 10);

                        $pdf->SetXY(22.648, 143.570-2); // Adjust for {No_Lesen}
                        $pdf->Write(0, $compcert);

                        $pdf->SetXY(22.648, 170.570); // Adjust for {No_Daftar_Syarikat}
                        $pdf->Write(0, $noDaftarSyarikat);

                        $pdf->SetXY(114.872, 97.258); // Adjust for {No_Siri}
                        $pdf->Write(0, $res['serial_no']);

                        $pdf->SetXY(123.872, 106.570); // Adjust for {Had_Terima}
                        $pdf->Write(0, $capacityValue);

                        $pdf->SetFillColor(255, 255, 255);  // cover up unneccesary text
                        $pdf->Rect(174.872, 106.570, 10, 10, 'F'); 

                        $pdf->SetXY(125.872, 115.258); // Adjust for {Senggatan}
                        $pdf->Write(0, $capacityDivision);

                        $pdf->SetFillColor(255, 255, 255);  // cover up unneccesary text
                        $pdf->Rect(176.872, 108.570, 10, 10, 'F'); 

                        # Adjust for {Jenis Penunjuk}
                        if ($res['jenis_penunjuk'] == 'DIGITAL'){
                            $pdf->Image($tickImage, 110.141, 129.637, 6);
                        }elseif ($res['jenis_penunjuk'] == 'DAIL'){
                            $pdf->Image($tickImage, 135.141, 129.637, 6);
                        }

                        # Adjust for {Keadaan Alat}
                        if ($res['stamping_type'] == 'NEW'){
                            $pdf->Image($tickImage, 110.141, 172.637, 6);
                        }elseif ($res['stamping_type'] == 'RENEWAL'){
                            $pdf->Image($tickImage, 135.141, 172.637, 6);
                        }

                        if (isset($companySignature) && $companySignature!=null && $companySignature!=""){
                            $pdf->Image($companySignature, 29.648, 187.637, 38.5);  // Adjust for company signature
                        }

                        if ($res['stamping_type'] == 'RENEWAL'){
                            $pdf->SetXY(115.141 , 196.637); // Adjust for {tarikh}
                            if (!empty($res['last_year_stamping_date'])){
                                $pdf->Write(0, date("d/m/Y", strtotime($res['last_year_stamping_date']))); 
                            } 

                            $pdf->SetXY(125.141 , 204.637); // Adjust for {Cawangan}
                            $pdf->Write(0, searchStateNameById($res['cawangan'], $db));

                            $pdf->SetXY(134.141 , 212.637); // Adjust for {no_penentusahan}
                            $pdf->Write(0, $res['no_daftar_lama']);
                        }
                    }
                }
            }
        }
        else{
            echo json_encode(
                array(
                    "status"=> "failed", 
                    "message"=> "Failed to get the data"
                )
            ); 
        }

        $select_stmt->close();
        $pdf->Output('D', "filled_metrology_".$_GET['file']."_form.pdf");
    }
    else if($file == 'ATP-AUTO MACHINE' && $validator == 'DE METROLOGY'){
        $fillFile = $deFormPrefix.'ATP.pdf';

        $pdf = new PDFWithEllipse();
        $pageCount = $pdf->setSourceFile($fillFile);

        $select_stmt = $db->prepare("SELECT * FROM stamping A LEFT JOIN stamping_ext B ON A.id = B.stamp_id WHERE A.id = ?");
        // Check if the statement is prepared successfully
        if ($select_stmt) {
            // Bind variables to the prepared statement
            $select_stmt->bind_param('s', $id); // 'i' indicates the type of $id (integer)
            $select_stmt->execute();
            $result = $select_stmt->get_result();
            $message = '';

            if ($res = $result->fetch_assoc()) {
                $branch = null;
                $address1 = null;
                $address2 = null;
                $address3 = null;
                $address4 = null;
                $address5 = null;
                $pic = null;
                $pic_phone = null;

                if($res['branch'] != null && $res['branch'] != ''){
                    $branch = $res['branch'];
                    $branchQuery = "SELECT * FROM branches WHERE id = $branch";
                    $branchDetail = mysqli_query($db, $branchQuery);
                    $branchRow = mysqli_fetch_assoc($branchDetail);
                    
                    if(!empty($branchRow)){
                        $address1 = $branchRow['address'];
                        $address2 = $branchRow['address2'];
                        $address3 = $branchRow['address3'];
                        $address4 = $branchRow['address4'];
                        $address5 = $branchRow['address5'];
                        $pic = $branchRow['pic'];
                        $pic_phone = $branchRow['pic_contact'];
                    }
                }

                $capacityValue = null;
                $capacityDivision = null;
                $capacity = $res['capacity'];
                if($capacity != null && $capacity != ''){
                    $capacityQuery = "SELECT * FROM capacity WHERE id = $capacity";
                    $capacityDetail = mysqli_query($db, $capacityQuery);
                    $capacityRow = mysqli_fetch_assoc($capacityDetail);

                    if(!empty($capacityRow)){
                        $capacityValue = $capacityRow['capacity'] . searchUnitNameById($capacityRow['units'], $db);
                        $capacityDivision = $capacityRow['division'] . searchUnitNameById($capacityRow['division_unit'], $db);
                    }
                }

                if ($status == 'Complete'){
                    $actualPrintDate = date("d/m/Y", strtotime($res['stamping_date']));
                }

                for ($pageNo = 1; $pageNo <= $pageCount; $pageNo++) {
                    $templateId = $pdf->importPage($pageNo);
                    $size = $pdf->getTemplateSize($templateId);
                    $pdf->AddPage($size['orientation'], [$size['width'], $size['height']]);
                    $pdf->useTemplate($templateId);
                
                    // Fill in the fields for the current page
                    $pdf->SetFont('Arial', '', 10);
                    
                    // Example field placements for each page (you'll adjust these according to your PDF)
                    if ($pageNo == 1) {
                        // Fill in the fields at the appropriate positions
                        $pdf->SetXY(60, 43); 
                        $pdf->Write(0, $actualPrintDate); 

                        $pdf->Image($tickImage, 74.159, 57.865, 6); // Adjust for Kegunaan Alat

                        $pdf->SetXY(135.121, 53.954-2); // Adjust for Jenama
                        $pdf->Write(0, searchBrandNameById($res['brand'], $db)); 
                        
                        $pdf->SetXY(147.112, 63.103-2); // Adjust for nama pembuat
                        $pdf->Write(0, searchCountryNameById($res['make_in'], $db)); 

                        $pdf->SetXY(15.666, 88.465-2); // Adjust for Customer Name
                        $pdf->SetFont('Arial', 'B', 10);
                        $pdf->Write(0, searchCustNameById($res['customers'], $db));
                        $pdf->SetFont('Arial', '', 10);

                        $pdf->SetXY(15.666, 94.901-2); // Adjust for {3. Alamat Pemilik Address 1 & 2}
                        $pdf->Write(0, $address1);

                        $pdf->SetXY(15.666, 101.418-2); // Adjust for {3. Alamat Pemilik Address 3}
                        $pdf->Write(0, $address2);
                        
                        $pdf->SetXY(15.666, 107.855-2); // Adjust for {3. Alamat Pemilik Address 4}
                        $pdf->Write(0, $address3 . ' ' . $address4);
                        
                        $pdf->SetXY(15.666, 112.855-2); // Adjust for {3. Alamat Pemilik Address 4}
                        $pdf->Write(0, $address5);

                        $pdf->SetXY(15.666, 126.474-2); // Adjust for {Company_Name}
                        $pdf->Write(0, $compname);

                        // $pdf->SetXY(132.084, 111.188-1.5); // Adjust for {jenis_alat}
                        // $pdf->Write(0, searchJenisAlatNameByid($res['jenis_alat'], $db).' - '. searchMachineNameById($res['machine_type'], $db));

                        $pdf->SetXY(137.577, 72.413-2); // Adjust for {Model}
                        $pdf->Write(0, searchModelNameById($res['model'], $db));

                        $pdf->SetXY(15.666, 144.725-2); // Adjust for {No_Lesen}
                        $pdf->Write(0, $compcert);

                        $pdf->SetXY(133.147, 81.900-2); // Adjust for {No_Siri}
                        $pdf->Write(0, $res['serial_no']);

                        $pdf->SetXY(143.051, 93.842-2); // Adjust for {Had_Terima}
                        $pdf->Write(0, $capacityValue);

                        $pdf->SetFillColor(255, 255, 255);  // cover up unneccesary text
                        $pdf->Rect(170.852, 93.842-2, 40, 10, 'F');

                        $pdf->SetXY(143.677+2, 106.795-2); // Adjust for {Senggatan}
                        $pdf->Write(0, $capacityDivision);

                        $pdf->SetFillColor(255, 255, 255);  // cover up unneccesary text
                        $pdf->Rect(173.019, 106.795-2, 40, 10, 'F');

                        $pdf->SetXY(15.666, 162.670-2); // Adjust for {no_daftar}
                        $pdf->Write(0, $noDaftarSyarikat);

                        # Adjust for {Jenis Penunjuk}
                        if ($res['jenis_penunjuk'] == 'DIGITAL'){
                            $pdf->Image($tickImage, 130.101+12, 126.394-5, 6);
                        }elseif ($res['jenis_penunjuk'] == 'DAIL'){
                            $pdf->Image($tickImage, 163.876+12, 126.394-5, 6);
                        }

                        // Adjust for {Keadaan Alat}
                        if ($res['stamping_type'] == 'NEW'){
                            $pdf->Image($tickImage, 130.101+12, 144.677-5, 6); 
                        }elseif ($res['stamping_type'] == 'RENEWAL'){
                            $pdf->Image($tickImage, 164.035+12, 144.677-5, 6);
                        }

                        if (isset($companySignature) && $companySignature!=null && $companySignature!=""){
                            $pdf->Image($companySignature, 29.648, 188.637, 38.5);  // Adjust for company signature
                        }

                        if ($res['stamping_type'] == 'RENEWAL'){
                            $pdf->SetXY(131.445, 162.670-2); // Adjust for {tarikh}
                            if (!empty($res['last_year_stamping_date'])){
                                $pdf->Write(0, date("d/m/Y", strtotime($res['last_year_stamping_date']))); 
                            } 

                            $pdf->SetXY(138.428, 172.029-2); // Adjust for {Cawangan}
                            $pdf->Write(0, searchStateNameById($res['cawangan'], $db));

                            $pdf->SetXY(150.788, 181.001-2); // Adjust for {no_penentusahan}
                            $pdf->Write(0, $res['no_daftar_lama']);
                        }
                    }
                }
            }
        }
        else{
            echo json_encode(
                array(
                    "status"=> "failed", 
                    "message"=> "Failed to get the data"
                )
            ); 
        }

        $select_stmt->close();
        $pdf->Output('D', "filled_".$deFormName."_".$_GET['file']."_form.pdf");
    }
    else if(str_contains($file, 'ATP') && $validator == 'METROLOGY'){
        $fillFile = 'forms/Metrology/ATP_FORM.pdf';

        $pdf = new PDFWithEllipse();
        $pageCount = $pdf->setSourceFile($fillFile);

        $select_stmt = $db->prepare("SELECT * FROM stamping A LEFT JOIN stamping_ext B ON A.id = B.stamp_id WHERE A.id = ?");
        // Check if the statement is prepared successfully
        if ($select_stmt) {
            // Bind variables to the prepared statement
            $select_stmt->bind_param('s', $id); // 'i' indicates the type of $id (integer)
            $select_stmt->execute();
            $result = $select_stmt->get_result();
            $message = '';

            if ($res = $result->fetch_assoc()) {
                $branch = null;
                $address1 = null;
                $address2 = null;
                $address3 = null;
                $address4 = null;
                $address5 = null;
                $pic = null;
                $pic_phone = null;

                if($res['branch'] != null && $res['branch'] != ''){
                    $branch = $res['branch'];
                    $branchQuery = "SELECT * FROM branches WHERE id = $branch";
                    $branchDetail = mysqli_query($db, $branchQuery);
                    $branchRow = mysqli_fetch_assoc($branchDetail);
                    
                    if(!empty($branchRow)){
                        $address1 = $branchRow['address'];
                        $address2 = $branchRow['address2'];
                        $address3 = $branchRow['address3'];
                        $address4 = $branchRow['address4'];
                        $address5 = $branchRow['address5'];
                        $pic = $branchRow['pic'];
                        $pic_phone = $branchRow['pic_contact'];
                    }
                }

                $capacityValue = null;
                $capacityDivision = null;
                $capacity = $res['capacity'];
                if($capacity != null && $capacity != ''){
                    $capacityQuery = "SELECT * FROM capacity WHERE id = $capacity";
                    $capacityDetail = mysqli_query($db, $capacityQuery);
                    $capacityRow = mysqli_fetch_assoc($capacityDetail);

                    if(!empty($capacityRow)){
                        $capacityValue = $capacityRow['capacity'] . searchUnitNameById($capacityRow['units'], $db);
                        $capacityDivision = $capacityRow['division'] . searchUnitNameById($capacityRow['division_unit'], $db);
                    }
                }

                if ($status == 'Complete'){
                    $actualPrintDate = date("d/m/Y", strtotime($res['stamping_date']));
                }

                for ($pageNo = 1; $pageNo <= $pageCount; $pageNo++) {
                    $templateId = $pdf->importPage($pageNo);
                    $size = $pdf->getTemplateSize($templateId);
                    $pdf->AddPage($size['orientation'], [$size['width'], $size['height']]);
                    $pdf->useTemplate($templateId);
                
                    // Fill in the fields for the current page
                    $pdf->SetFont('Arial', '', 10);
                    
                    // Example field placements for each page (you'll adjust these according to your PDF)
                    if ($pageNo == 1) {
                        // Fill in the fields at the appropriate positions
                        $pdf->SetXY(55, 49); 
                        $pdf->Write(0, $actualPrintDate);

                        $pdf->Image($tickImage, 72.526, 62.865, 6);  // Adjust for Perdagangan

                        $pdf->SetXY(115.704, 57.5); // Adjust for Jenama
                        $pdf->Write(0, searchBrandNameById($res['brand'], $db)); 

                        $pdf->SetXY(127.704, 65); // Adjust for nama pembuat
                        $pdf->Write(0, searchCountryNameById($res['make_in'], $db)); 

                        $pdf->SetFillColor(255, 255, 255);  // cover up unneccesary text
                        $pdf->Rect(14.648, 85, 70, 20, 'F');

                        $pdf->SetFont('Arial', 'B', 8);
                        $pdf->SetXY(14.648, 87.063); // Adjust for Customer Name
                        $pdf->Write(0, searchCustNameById($res['customers'], $db));
                        $pdf->SetFont('Arial', '', 8);

                        $pdf->SetXY(14.648, 91.133); // Adjust for {3. Alamat Pemilik Address 1}
                        $pdf->Write(0, $address1);

                        $pdf->SetXY(14.648, 96.188); // Adjust for {3. Alamat Pemilik Address 2}
                        $pdf->Write(0, $address2);
                        
                        $pdf->SetXY(14.648, 101.258); // Adjust for {3. Alamat Pemilik Address 3 & 4}
                        $pdf->Write(0, $address3);

                        $pdf->SetXY(14.648, 106.258); // Adjust for {3. Alamat Pemilik Address 3 & 4}
                        $pdf->Write(0, $address4 . ' ' . $address5);

                        $pdf->SetFont('Arial', '', 10);

                        $pdf->SetXY(120.872, 89.258); // Adjust for {Model}
                        $pdf->Write(0, searchModelNameById($res['model'], $db));

                        $pdf->SetFont('Arial', '', 8);
                        $pdf->SetXY(22.648, 118.570); // Adjust for {company name}
                        $pdf->Write(0, $compname);
                        $pdf->SetFont('Arial', '', 10);

                        $pdf->SetXY(22.648, 143.570-2); // Adjust for {No_Lesen}
                        $pdf->Write(0, $compcert);

                        $pdf->SetXY(22.648, 170.570); // Adjust for {No_Daftar_Syarikat}
                        $pdf->Write(0, $noDaftarSyarikat);

                        $pdf->SetXY(114.872, 97.258); // Adjust for {No_Siri}
                        $pdf->Write(0, $res['serial_no']);

                        $pdf->SetXY(123.872, 106.570); // Adjust for {Had_Terima}
                        $pdf->Write(0, $capacityValue);

                        $pdf->SetFillColor(255, 255, 255);  // cover up unneccesary text
                        $pdf->Rect(174.872, 106.570, 10, 10, 'F'); 

                        $pdf->SetXY(125.872, 115.258); // Adjust for {Senggatan}
                        $pdf->Write(0, $capacityDivision);

                        $pdf->SetFillColor(255, 255, 255);  // cover up unneccesary text
                        $pdf->Rect(176.872, 108.570, 10, 10, 'F'); 

                        # Adjust for {Jenis Penunjuk}
                        if ($res['jenis_penunjuk'] == 'DIGITAL'){
                            $pdf->Image($tickImage, 109.141, 129.637, 6);
                        }elseif ($res['jenis_penunjuk'] == 'DAIL'){
                            $pdf->Image($tickImage, 134.141, 129.637, 6);
                        }

                        # Adjust for {Keadaan Alat}
                        if ($res['stamping_type'] == 'NEW'){
                            $pdf->Image($tickImage, 109.141, 172.637, 6);
                        }elseif ($res['stamping_type'] == 'RENEWAL'){
                            $pdf->Image($tickImage, 134.141, 172.637, 6);
                        }

                        if (isset($companySignature) && $companySignature!=null && $companySignature!=""){
                            $pdf->Image($companySignature, 27.648, 187.637, 38.5);  // Adjust for company signature
                        }

                        if ($res['stamping_type'] == 'RENEWAL'){
                            $pdf->SetXY(115.141 , 196.637); // Adjust for {tarikh}
                            if (!empty($res['last_year_stamping_date'])){
                                $pdf->Write(0, date("d/m/Y", strtotime($res['last_year_stamping_date']))); 
                            }

                            $pdf->SetXY(125.141 , 204.637); // Adjust for {Cawangan}
                            $pdf->Write(0, searchStateNameById($res['cawangan'], $db));

                            $pdf->SetXY(134.141 , 212.637); // Adjust for {no_penentusahan}
                            $pdf->Write(0, $res['no_daftar_lama']);
                        }
                    }
                }

            }
        }
        else{
            echo json_encode(
                array(
                    "status"=> "failed", 
                    "message"=> "Failed to get the data"
                )
            ); 
        }

        $select_stmt->close();
        $pdf->Output('D', "filled_metrology_".$_GET['file']."_form.pdf");
    }
    else if(str_contains($file, 'ATP') && $validator == 'DE METROLOGY'){
        $fillFile = $deFormPrefix.'ATP.pdf';

        $pdf = new PDFWithEllipse();
        $pageCount = $pdf->setSourceFile($fillFile);

        $select_stmt = $db->prepare("SELECT * FROM stamping A LEFT JOIN stamping_ext B ON A.id = B.stamp_id WHERE A.id = ?");
        // Check if the statement is prepared successfully
        if ($select_stmt) {
            // Bind variables to the prepared statement
            $select_stmt->bind_param('s', $id); // 'i' indicates the type of $id (integer)
            $select_stmt->execute();
            $result = $select_stmt->get_result();
            $message = '';

            if ($res = $result->fetch_assoc()) {
                $branch = null;
                $address1 = null;
                $address2 = null;
                $address3 = null;
                $address4 = null;
                $address5 = null;
                $pic = null;
                $pic_phone = null;

                if($res['branch'] != null && $res['branch'] != ''){
                    $branch = $res['branch'];
                    $branchQuery = "SELECT * FROM branches WHERE id = $branch";
                    $branchDetail = mysqli_query($db, $branchQuery);
                    $branchRow = mysqli_fetch_assoc($branchDetail);
                    
                    if(!empty($branchRow)){
                        $address1 = $branchRow['address'];
                        $address2 = $branchRow['address2'];
                        $address3 = $branchRow['address3'];
                        $address4 = $branchRow['address4'];
                        $address5 = $branchRow['address5'];
                        $pic = $branchRow['pic'];
                        $pic_phone = $branchRow['pic_contact'];
                    }
                }

                $capacityValue = null;
                $capacityDivision = null;
                $capacity = $res['capacity'];
                if($capacity != null && $capacity != ''){
                    $capacityQuery = "SELECT * FROM capacity WHERE id = $capacity";
                    $capacityDetail = mysqli_query($db, $capacityQuery);
                    $capacityRow = mysqli_fetch_assoc($capacityDetail);

                    if(!empty($capacityRow)){
                        $capacityValue = $capacityRow['capacity'] . searchUnitNameById($capacityRow['units'], $db);
                        $capacityDivision = $capacityRow['division'] . searchUnitNameById($capacityRow['division_unit'], $db);
                    }
                }

                if ($status == 'Complete'){
                    $actualPrintDate = date("d/m/Y", strtotime($res['stamping_date']));
                }

                for ($pageNo = 1; $pageNo <= $pageCount; $pageNo++) {
                    $templateId = $pdf->importPage($pageNo);
                    $size = $pdf->getTemplateSize($templateId);
                    $pdf->AddPage($size['orientation'], [$size['width'], $size['height']]);
                    $pdf->useTemplate($templateId);
                
                    // Fill in the fields for the current page
                    $pdf->SetFont('Arial', '', 10);
                    
                    // Example field placements for each page (you'll adjust these according to your PDF)
                    if ($pageNo == 1) {
                        // Fill in the fields at the appropriate positions
                        $pdf->SetXY(60, 43); 
                        $pdf->Write(0, $actualPrintDate);

                        $pdf->Image($tickImage, 74.159, 57.865, 6); // Adjust for Kegunaan Alat

                        $pdf->SetXY(135.121, 53.954-2); // Adjust for Jenama
                        $pdf->Write(0, searchBrandNameById($res['brand'], $db)); 
                        
                        $pdf->SetXY(147.112, 63.103-2); // Adjust for nama pembuat
                        $pdf->Write(0, searchCountryNameById($res['make_in'], $db)); 

                        $pdf->SetXY(15.666, 88.465-2); // Adjust for Customer Name
                        $pdf->SetFont('Arial', 'B', 10);
                        $pdf->Write(0, searchCustNameById($res['customers'], $db));
                        $pdf->SetFont('Arial', '', 10);

                        $pdf->SetXY(15.666, 94.901-2); // Adjust for {3. Alamat Pemilik Address 1 & 2}
                        $pdf->Write(0, $address1);

                        $pdf->SetXY(15.666, 101.418-2); // Adjust for {3. Alamat Pemilik Address 3}
                        $pdf->Write(0, $address2);
                        
                        $pdf->SetXY(15.666, 107.855-2); // Adjust for {3. Alamat Pemilik Address 4}
                        $pdf->Write(0, $address3 . ' ' . $address4);
                        
                        $pdf->SetXY(15.666, 112.855-2); // Adjust for {3. Alamat Pemilik Address 4}
                        $pdf->Write(0, $address5);

                        $pdf->SetXY(15.666, 126.474-2); // Adjust for {Company_Name}
                        $pdf->Write(0, $compname);

                        // $pdf->SetXY(132.084, 111.188-1.5); // Adjust for {jenis_alat}
                        // $pdf->Write(0, searchJenisAlatNameByid($res['jenis_alat'], $db).' - '. searchMachineNameById($res['machine_type'], $db));

                        $pdf->SetXY(137.577, 72.413-2); // Adjust for {Model}
                        $pdf->Write(0, searchModelNameById($res['model'], $db));

                        $pdf->SetXY(15.666, 144.725-2); // Adjust for {No_Lesen}
                        $pdf->Write(0, $compcert);

                        $pdf->SetXY(133.147, 81.900-2); // Adjust for {No_Siri}
                        $pdf->Write(0, $res['serial_no']);

                        $pdf->SetXY(143.051, 93.842-2); // Adjust for {Had_Terima}
                        $pdf->Write(0, $capacityValue);

                        $pdf->SetFillColor(255, 255, 255);  // cover up unneccesary text
                        $pdf->Rect(170.852, 93.842-2, 40, 10, 'F');

                        $pdf->SetXY(143.677+2, 106.795-2); // Adjust for {Senggatan}
                        $pdf->Write(0, $capacityDivision);

                        $pdf->SetFillColor(255, 255, 255);  // cover up unneccesary text
                        $pdf->Rect(173.019, 106.795-2, 40, 10, 'F');

                        $pdf->SetXY(15.666, 162.670-2); // Adjust for {no_daftar}
                        $pdf->Write(0, $noDaftarSyarikat);

                        # Adjust for {Jenis Penunjuk}
                        if ($res['jenis_penunjuk'] == 'DIGITAL'){
                            $pdf->Image($tickImage, 130.422+12, 126.394-5, 6);
                        }elseif ($res['jenis_penunjuk'] == 'DAIL'){
                            $pdf->Image($tickImage, 163.876+12, 126.394-5, 6);
                        }

                        // Adjust for {Keadaan Alat}
                        if ($res['stamping_type'] == 'NEW'){
                            $pdf->Image($tickImage, 130.101+12, 144.677-5, 6); 
                        }elseif ($res['stamping_type'] == 'RENEWAL'){
                            $pdf->Image($tickImage, 164.035+12, 144.677-5, 6);
                        }

                        if (isset($companySignature) && $companySignature!=null && $companySignature!=""){
                            $pdf->Image($companySignature, 29.648, 188.637, 38.5);  // Adjust for company signature
                        }

                        if ($res['stamping_type'] == 'RENEWAL') {
                            $pdf->SetXY(131.445, 162.670-2); // Adjust for {tarikh}
                            if (!empty($res['last_year_stamping_date'])){
                                $pdf->Write(0, date("d/m/Y", strtotime($res['last_year_stamping_date']))); 
                            } 

                            $pdf->SetXY(138.428, 172.029-2); // Adjust for {Cawangan}
                            $pdf->Write(0, searchStateNameById($res['cawangan'], $db));

                            $pdf->SetXY(150.788, 181.001-2); // Adjust for {no_penentusahan}
                            $pdf->Write(0, $res['no_daftar_lama']);
                        }

                        
                    }
                }

            }
        }
        else{
            echo json_encode(
                array(
                    "status"=> "failed", 
                    "message"=> "Failed to get the data"
                )
            ); 
        }

        $select_stmt->close();
        $pdf->Output('D', "filled_".$deFormName."_".$_GET['file']."_form.pdf");
    }
    else if($file == 'ATS' && $validator == 'METROLOGY'){
        $fillFile = 'forms/Metrology/ATS_FORM.pdf';

        $pdf = new PDFWithEllipse();
        $pageCount = $pdf->setSourceFile($fillFile);

        $select_stmt = $db->prepare("SELECT * FROM stamping A LEFT JOIN stamping_ext B ON A.id = B.stamp_id WHERE A.id = ?");
        // Check if the statement is prepared successfully
        if ($select_stmt) {
            // Bind variables to the prepared statement
            $select_stmt->bind_param('s', $id); // 'i' indicates the type of $id (integer)
            $select_stmt->execute();
            $result = $select_stmt->get_result();
            $message = '';

            if ($res = $result->fetch_assoc()) {
                $branch = null;
                $address1 = null;
                $address2 = null;
                $address3 = null;
                $address4 = null;
                $address5 = null;
                $pic = null;
                $pic_phone = null;

                if($res['branch'] != null && $res['branch'] != ''){
                    $branch = $res['branch'];
                    $branchQuery = "SELECT * FROM branches WHERE id = $branch";
                    $branchDetail = mysqli_query($db, $branchQuery);
                    $branchRow = mysqli_fetch_assoc($branchDetail);
                    
                    if(!empty($branchRow)){
                        $address1 = $branchRow['address'];
                        $address2 = $branchRow['address2'];
                        $address3 = $branchRow['address3'];
                        $address4 = $branchRow['address4'];
                        $address5 = $branchRow['address5'];
                        $pic = $branchRow['pic'];
                        $pic_phone = $branchRow['pic_contact'];
                    }
                }

                $capacityValue = null;
                $capacityDivision = null;
                $capacity = $res['capacity'];
                if($capacity != null && $capacity != ''){
                    $capacityQuery = "SELECT * FROM capacity WHERE id = $capacity";
                    $capacityDetail = mysqli_query($db, $capacityQuery);
                    $capacityRow = mysqli_fetch_assoc($capacityDetail);

                    if(!empty($capacityRow)){
                        $capacityValue = $capacityRow['capacity'] . searchUnitNameById($capacityRow['units'], $db);
                        $capacityDivision = $capacityRow['division'] . searchUnitNameById($capacityRow['division_unit'], $db);
                    }
                }
                if ($status == 'Complete'){
                    $actualPrintDate = date("d/m/Y", strtotime($res['stamping_date']));
                }

                for ($pageNo = 1; $pageNo <= $pageCount; $pageNo++) {
                    $templateId = $pdf->importPage($pageNo);
                    $size = $pdf->getTemplateSize($templateId);
                    $pdf->AddPage($size['orientation'], [$size['width'], $size['height']]);
                    $pdf->useTemplate($templateId);
                
                    // Fill in the fields for the current page
                    $pdf->SetFont('Arial', '', 10);
                    
                    // Example field placements for each page (you'll adjust these according to your PDF)
                    if ($pageNo == 1) {
                        // Fill in the fields at the appropriate positions
                        $pdf->SetXY(58, 56); 
                        $pdf->Write(0, $actualPrintDate); 

                        $pdf->Image($tickImage, 59.526, 74.865-1, 6);  // Adjust for Perdagangan

                        $pdf->SetXY(140.704, 67.5-1); // Adjust for Jenama
                        $pdf->Write(0, searchBrandNameById($res['brand'], $db)); 

                        $pdf->SetXY(150.704, 76.5); // Adjust for nama pembuat
                        $pdf->Write(0, searchCountryNameById($res['make_in'], $db)); 

                        $pdf->SetFont('Arial', 'B', 10);
                        $pdf->SetXY(18.648, 103.063-1); // Adjust for Customer Name
                        $pdf->Write(0, searchCustNameById($res['customers'], $db));
                        $pdf->SetFont('Arial', '', 10);

                        $pdf->SetXY(18.648, 107.133); // Adjust for {3. Alamat Pemilik Address 1}
                        $pdf->Write(0, $address1);

                        $pdf->SetXY(18.648, 111.188+1); // Adjust for {3. Alamat Pemilik Address 2}
                        $pdf->Write(0, $address2);
                        
                        $pdf->SetXY(18.648, 117.258); // Adjust for {3. Alamat Pemilik Address 3}
                        $pdf->Write(0, $address3);

                        $pdf->SetXY(18.648, 122.258); // Adjust for {3. Alamat Pemilik Address 4}
                        $pdf->Write(0, $address4);

                        $pdf->SetXY(18.648, 125.258); // Adjust for {3. Alamat Pemilik Address 5}
                        $pdf->Write(0, $address5);

                        $pdf->SetFillColor(255, 255, 255);  // cover up unneccesary text
                        $pdf->Rect(140.942, 90.294, 20, 10, 'F'); 
                        
                        $pdf->SetXY(140.942 , 100.294-2.4); // Adjust for {Jenis_alat}
                        $pdf->Write(0, searchJenisAlatNameByid($res['jenis_alat'], $db).' - ');
                        
                        $pdf->SetXY(140.942 , 104.294-2.4); // Adjust for {Jenis_alat}
                        $pdf->Write(0, searchMachineNameById($res['machine_type'], $db));

                        $pdf->SetXY(140.942 , 110.294-3); // Adjust for {Model}
                        $pdf->Write(0, searchModelNameById($res['model'], $db));

                        $pdf->SetXY(46.648, 127.570); // Adjust for {company name}
                        $pdf->Write(0, $compname);

                        $pdf->SetXY(16.648, 145.570-2); // Adjust for {No_Lesen}
                        $pdf->Write(0, $compcert);

                        $pdf->SetXY(16.648, 165.570-2); // Adjust for {No_Daftar_Syarikat}
                        $pdf->Write(0, $noDaftarSyarikat);

                        $pdf->SetXY(140.872, 117.258); // Adjust for {No_Siri}
                        $pdf->Write(0, $res['serial_no']);

                        $pdf->SetXY(148.872, 147.570); // Adjust for {Had_Terima}
                        $pdf->Write(0, $capacityValue);

                        $pdf->SetFillColor(255, 255, 255);  // cover up unneccesary text
                        $pdf->Rect(185.872, 147.570, 10, 10, 'F'); 

                        $pdf->SetXY(149.872, 157.258); // Adjust for {Senggatan}
                        $pdf->Write(0, $capacityDivision);

                        $pdf->SetFillColor(255, 255, 255);  // cover up unneccesary text
                        $pdf->Rect(190.872, 157.570, 10, 10, 'F'); 

                        # Adjust for {Keadaan Alat}
                        if ($res['stamping_type'] == 'NEW'){
                            $pdf->Image($tickImage, 126.141, 177.637, 6);
                        }elseif ($res['stamping_type'] == 'RENEWAL'){
                            $pdf->Image($tickImage, 172.141, 177.637, 6);
                        }
                        
                        if (isset($companySignature) && $companySignature!=null && $companySignature!=""){
                            $pdf->Image($companySignature, 28, 198, 42);  // Adjust for company signature
                        }

                        if ($res['stamping_type'] == 'RENEWAL'){
                            $pdf->SetXY(140.141 , 205.637); // Adjust for {tarikh}
                            if (!empty($res['last_year_stamping_date'])){
                                $pdf->Write(0, date("d/m/Y", strtotime($res['last_year_stamping_date']))); 
                            } 

                            $pdf->SetXY(146.141 , 215.637); // Adjust for {Cawangan}
                            $pdf->Write(0, searchStateNameById($res['cawangan'], $db));

                            $pdf->SetXY(156.141 , 225.637); // Adjust for {no_penentusahan}
                            $pdf->Write(0, $res['no_daftar_lama']);
                        }
                    }
                }

            }
        }
        else{
            echo json_encode(
                array(
                    "status"=> "failed", 
                    "message"=> "Failed to get the data"
                )
            ); 
        }

        $select_stmt->close();
        $pdf->Output('D', "filled_metrology_".$_GET['file']."_form.pdf");
    }
    else if($file == 'ATS' && $validator == 'DE METROLOGY'){
        $fillFile = $deFormPrefix.'ATS.pdf';

        $pdf = new PDFWithEllipse();
        $pageCount = $pdf->setSourceFile($fillFile);

        $select_stmt = $db->prepare("SELECT * FROM stamping A LEFT JOIN stamping_ext B ON A.id = B.stamp_id WHERE A.id = ?");
        // Check if the statement is prepared successfully
        if ($select_stmt) {
            // Bind variables to the prepared statement
            $select_stmt->bind_param('s', $id); // 'i' indicates the type of $id (integer)
            $select_stmt->execute();
            $result = $select_stmt->get_result();
            $message = '';

            if ($res = $result->fetch_assoc()) {
                $branch = null;
                $address1 = null;
                $address2 = null;
                $address3 = null;
                $address4 = null;
                $address5 = null;
                $pic = null;
                $pic_phone = null;

                if($res['branch'] != null && $res['branch'] != ''){
                    $branch = $res['branch'];
                    $branchQuery = "SELECT * FROM branches WHERE id = $branch";
                    $branchDetail = mysqli_query($db, $branchQuery);
                    $branchRow = mysqli_fetch_assoc($branchDetail);
                    
                    if(!empty($branchRow)){
                        $address1 = $branchRow['address'];
                        $address2 = $branchRow['address2'];
                        $address3 = $branchRow['address3'];
                        $address4 = $branchRow['address4'];
                        $address5 = $branchRow['address5'];
                        $pic = $branchRow['pic'];
                        $pic_phone = $branchRow['pic_contact'];
                    }
                }

                $capacityValue = null;
                $capacityDivision = null;
                $capacity = $res['capacity'];
                if($capacity != null && $capacity != ''){
                    $capacityQuery = "SELECT * FROM capacity WHERE id = $capacity";
                    $capacityDetail = mysqli_query($db, $capacityQuery);
                    $capacityRow = mysqli_fetch_assoc($capacityDetail);

                    if(!empty($capacityRow)){
                        $capacityValue = $capacityRow['capacity'] . searchUnitNameById($capacityRow['units'], $db);
                        $capacityDivision = $capacityRow['division'] . searchUnitNameById($capacityRow['division_unit'], $db);
                    }
                }

                if ($status == 'Complete'){
                    $actualPrintDate = date("d/m/Y", strtotime($res['stamping_date']));
                }

                for ($pageNo = 1; $pageNo <= $pageCount; $pageNo++) {
                    $templateId = $pdf->importPage($pageNo);
                    $size = $pdf->getTemplateSize($templateId);
                    $pdf->AddPage($size['orientation'], [$size['width'], $size['height']]);
                    $pdf->useTemplate($templateId);
                
                    // Fill in the fields for the current page
                    $pdf->SetFont('Arial', '', 10);
                    
                    // Example field placements for each page (you'll adjust these according to your PDF)
                    if ($pageNo == 1) {
                        // Fill in the fields at the appropriate positions
                        $pdf->SetXY(58, 53); 
                        $pdf->Write(0, $actualPrintDate);

                        $pdf->Image($tickImage, 65.159, 69.865, 6); // Adjust for Kegunaan Alat

                        $pdf->SetFillColor(255, 255, 255);  // cover up unneccesary text
                        $pdf->Rect(130.635, 59.669-3, 70, 30, 'F');

                        $pdf->SetXY(130.635, 59.669-1); // Adjust for Jenama
                        $pdf->Write(0, searchBrandNameById($res['brand'], $db)); 

                        $pdf->SetFillColor(255, 255, 255);  // cover up unneccesary text
                        $pdf->Rect(145.803, 93.956-3, 50, 15, 'F');  
                        
                        $pdf->SetXY(142.803, 93.956-1); // Adjust for nama pembuat
                        $pdf->Write(0, searchCountryNameById($res['make_in'], $db)); 

                        $pdf->SetXY(22.648, 103.063-2); // Adjust for Customer Name
                        $pdf->SetFont('Arial', 'B', 10);
                        $pdf->Write(0, searchCustNameById($res['customers'], $db));
                        $pdf->SetFont('Arial', '', 10);

                        $pdf->SetXY(22.648, 107.133-2); // Adjust for {3. Alamat Pemilik Address 1}
                        $pdf->Write(0, $address1);

                        $pdf->SetXY(22.648, 111.188-2); // Adjust for {3. Alamat Pemilik Address 2}
                        $pdf->Write(0, $address2);
                        
                        $pdf->SetXY(22.648, 115.258-2); // Adjust for {3. Alamat Pemilik Address 3}
                        $pdf->Write(0, $address3);
                        
                        $pdf->SetXY(22.648, 119.258-2); // Adjust for {3. Alamat Pemilik Address 4}
                        $pdf->Write(0, $address4);
                        
                        $pdf->SetXY(22.648, 122.258-2); // Adjust for {3. Alamat Pemilik Address 5}
                        $pdf->Write(0, $address5);

                        $pdf->SetXY(21.648, 132.490-2); // Adjust for {Company_Name}
                        $pdf->Write(0, $compname);

                        $pdf->SetFillColor(255, 255, 255);  // cover up unneccesary text
                        $pdf->Rect(132.084, 111.188-3, 40, 10, 'F');

                        $pdf->SetXY(132.084, 111.188-1.5); // Adjust for {jenis_alat}
                        $pdf->Write(0, searchJenisAlatNameByid($res['jenis_alat'], $db).' - '. searchMachineNameById($res['machine_type'], $db));

                        $pdf->SetXY(130.942 , 120.294-2); // Adjust for {Model}
                        $pdf->Write(0, searchModelNameById($res['model'], $db));

                        $pdf->SetXY(22.648, 150.570-2); // Adjust for {No_Lesen}
                        $pdf->Write(0, $compcert);

                        $pdf->SetXY(126.872, 128.420-2); // Adjust for {No_Siri}
                        $pdf->Write(0, $res['serial_no']);

                        $pdf->SetFillColor(255, 255, 255);  // cover up unneccesary text
                        $pdf->Rect(145.803, 136.545-3, 55, 10, 'F');  

                        $pdf->SetXY(145.803, 136.545-1); // Adjust for {Had_Terima}
                        $pdf->Write(0, $capacityValue);

                        $pdf->SetFillColor(255, 255, 255);  // cover up unneccesary text
                        $pdf->Rect(145.803, 150.570-3, 55, 10, 'F');  

                        $pdf->SetXY(141.803, 149.570); // Adjust for {Senggatan}
                        $pdf->Write(0, $capacityDivision);

                        $pdf->SetXY(22.648 , 168.637-2); // Adjust for {no_daftar_syarikat}
                        $pdf->Write(0, $noDaftarSyarikat);

                        // Adjust for {Keadaan Alat}
                        if ($res['stamping_type'] == 'NEW'){
                            $pdf->Image($tickImage, 124.118+10, 168.637-5, 6); 
                        }elseif ($res['stamping_type'] == 'RENEWAL'){
                            $pdf->Image($tickImage, 155.141+10, 168.637-5, 6);
                        }

                        // $pdf->SetFillColor(0, 0, 0);  // cover up unneccesary text
                        // $pdf->Rect(16.938, 205.223-3, 50, 2, 'F');  
                        
                        if (isset($companySignature) && $companySignature!=null && $companySignature!=""){
                            $pdf->Image($companySignature, 24, 184.223, 35);  // Adjust for company signature
                        }

                        if ($res['stamping_type'] == 'RENEWAL'){
                            $pdf->SetXY(126.243 , 184.902-2); // Adjust for {tarikh}
                            if (!empty($res['last_year_stamping_date'])){
                                $pdf->Write(0, date("d/m/Y", strtotime($res['last_year_stamping_date']))); 
                            } 

                            $pdf->SetXY(132.582 , 193.027-2); // Adjust for {Cawangan}
                            $pdf->Write(0, searchStateNameById($res['cawangan'], $db));
    
                            $pdf->SetXY(143.884 , 201.153-2); // Adjust for {no_penentusahan}
                            $pdf->Write(0, $res['no_daftar_lama']);
                        }
                        
                    }
                }

            }
        }
        else{
            echo json_encode(
                array(
                    "status"=> "failed", 
                    "message"=> "Failed to get the data"
                )
            ); 
        }

        $select_stmt->close();
        $pdf->Output('D', "filled_".$deFormName."_".$_GET['file']."_form.pdf");
    }
    else if($file == 'ATE' && $validator == 'METROLOGY'){
        $fillFile = 'forms/Metrology/ATE_FORM.pdf';

        $pdf = new PDFWithEllipse();
        $pageCount = $pdf->setSourceFile($fillFile);

        $select_stmt = $db->prepare("SELECT * FROM stamping A LEFT JOIN stamping_ext B ON A.id = B.stamp_id WHERE A.id = ?");
        // Check if the statement is prepared successfully
        if ($select_stmt) {
            // Bind variables to the prepared statement
            $select_stmt->bind_param('s', $id); // 'i' indicates the type of $id (integer)
            $select_stmt->execute();
            $result = $select_stmt->get_result();
            $message = '';

            if ($res = $result->fetch_assoc()) {
                $branch = null;
                $address1 = null;
                $address2 = null;
                $address3 = null;
                $address4 = null;
                $address5 = null;
                $pic = null;
                $pic_phone = null;

                if($res['branch'] != null && $res['branch'] != ''){
                    $branch = $res['branch'];
                    $branchQuery = "SELECT * FROM branches WHERE id = $branch";
                    $branchDetail = mysqli_query($db, $branchQuery);
                    $branchRow = mysqli_fetch_assoc($branchDetail);
                    
                    if(!empty($branchRow)){
                        $address1 = $branchRow['address'];
                        $address2 = $branchRow['address2'];
                        $address3 = $branchRow['address3'];
                        $address4 = $branchRow['address4'];
                        $address5 = $branchRow['address5'];
                        $pic = $branchRow['pic'];
                        $pic_phone = $branchRow['pic_contact'];
                    }
                }

                $capacityValue = null;
                $capacityDivision = null;
                $capacity = $res['capacity'];
                if($capacity != null && $capacity != ''){
                    $capacityQuery = "SELECT * FROM capacity WHERE id = $capacity";
                    $capacityDetail = mysqli_query($db, $capacityQuery);
                    $capacityRow = mysqli_fetch_assoc($capacityDetail);

                    if(!empty($capacityRow)){
                        $capacityValue = $capacityRow['capacity'] . searchUnitNameById($capacityRow['units'], $db);
                        $capacityDivision = $capacityRow['division'] . searchUnitNameById($capacityRow['division_unit'], $db);
                    }
                }

                if ($status == 'Complete'){
                    $actualPrintDate = date("d/m/Y", strtotime($res['stamping_date']));
                }

                for ($pageNo = 1; $pageNo <= $pageCount; $pageNo++) {
                    $templateId = $pdf->importPage($pageNo);
                    $size = $pdf->getTemplateSize($templateId);
                    $pdf->AddPage($size['orientation'], [$size['width'], $size['height']]);
                    $pdf->useTemplate($templateId);
                
                    // Fill in the fields for the current page
                    $pdf->SetFont('Arial', '', 10);
                    
                    // Example field placements for each page (you'll adjust these according to your PDF)
                    if ($pageNo == 1) {
                        // Fill in the fields at the appropriate positions
                        $pdf->SetXY(58, 55); 
                        $pdf->Write(0, $actualPrintDate);

                        $pdf->Image($tickImage, 62.526, 69.865, 6);  // Adjust for Perdagangan

                        $pdf->SetXY(133.704, 63.5); // Adjust for Jenama
                        $pdf->Write(0, searchBrandNameById($res['brand'], $db)); 

                        $pdf->SetXY(142.704, 72.5); // Adjust for nama pembuat
                        $pdf->Write(0, searchCountryNameById($res['make_in'], $db)); 

                        $pdf->SetFont('Arial', 'B', 10);
                        $pdf->SetXY(16.648, 98.063); // Adjust for Customer Name
                        $pdf->Write(0, searchCustNameById($res['customers'], $db));
                        $pdf->SetFont('Arial', '', 10);

                        $pdf->SetXY(16.648, 107.133); // Adjust for {3. Alamat Pemilik Address 1}
                        $pdf->Write(0, $address1);

                        $pdf->SetXY(16.648, 115.188); // Adjust for {3. Alamat Pemilik Address 2}
                        $pdf->Write(0, $address2);
                        
                        $pdf->SetXY(16.648, 123.258); // Adjust for {3. Alamat Pemilik Address 3 & 4}
                        $pdf->Write(0, $address3 . ' ' . $address4);

                        $pdf->SetXY(16.648, 129.258); // Adjust for {3. Alamat Pemilik Address 5}
                        $pdf->Write(0, $address5);

                        $pdf->SetFillColor(255, 255, 255);  // cover up unneccesary text
                        $pdf->Rect(132.942, 87.294, 20, 5, 'F'); 
                        
                        $pdf->SetXY(134.942, 90.294); // Adjust for {Jenis_alat}
                        $pdf->Write(0, searchJenisAlatNameByid($res['jenis_alat'], $db).' - '. searchMachineNameById($res['machine_type'], $db));

                        $pdf->SetXY(134.942 , 98.294); // Adjust for {Model}
                        $pdf->Write(0, searchModelNameById($res['model'], $db));

                        $pdf->SetXY(16.648, 140.570); // Adjust for {company name}
                        $pdf->Write(0, $compname);

                        $pdf->SetXY(16.648, 157.570); // Adjust for {No_Lesen}
                        $pdf->Write(0, $compcert);

                        $pdf->SetXY(16.648, 183.570); // Adjust for {No_Daftar_Syarikat}
                        $pdf->Write(0, $noDaftarSyarikat);

                        $pdf->SetXY(129.872, 106.258); // Adjust for {No_Siri}
                        $pdf->Write(0, $res['serial_no']);

                        # Adjust for {Klass}
                        if ($res['class'] == 'II'){
                            $pdf->Image($tickImage, 145.141, 112.637, 6);
                        }elseif ($res['class'] == 'I'){
                            $pdf->Image($tickImage, 186.141, 112.637, 6);
                        }

                        $pdf->SetXY(138.872, 158.570); // Adjust for {Had_Terima}
                        $pdf->Write(0, $capacityValue);

                        $pdf->SetFillColor(255, 255, 255);  // cover up unneccesary text
                        $pdf->Rect(190.872, 152.570, 10, 10, 'F'); 

                        $pdf->SetXY(135.872, 167.258); // Adjust for {Senggatan}
                        $pdf->Write(0, $capacityDivision);

                        $pdf->SetFillColor(255, 255, 255);  // cover up unneccesary text
                        $pdf->Rect(190.872, 162.570, 10, 10, 'F'); 

                        # Adjust for {Keadaan Alat}
                        if ($res['stamping_type'] == 'NEW'){
                            $pdf->Image($tickImage, 146.141, 176.637, 6);
                        }elseif ($res['stamping_type'] == 'RENEWAL'){
                            $pdf->Image($tickImage, 177.141, 176.637, 6);
                        }

                        if (isset($companySignature) && $companySignature!=null && $companySignature!=""){
                            $pdf->Image($companySignature, 30, 199, 35);  // Adjust for company signature
                        }

                        if ($res['stamping_type'] == 'RENEWAL'){
                            $pdf->SetXY(126.141 , 201.5); // Adjust for {tarikh}
                            if (!empty($res['last_year_stamping_date'])){
                                $pdf->Write(0, date("d/m/Y", strtotime($res['last_year_stamping_date']))); 
                            } 

                            $pdf->SetXY(136.141 , 210.637); // Adjust for {Cawangan}
                            $pdf->Write(0, searchStateNameById($res['cawangan'], $db));

                            $pdf->SetXY(146.141 , 218.637); // Adjust for {no_penentusahan}
                            $pdf->Write(0, $res['no_daftar_lama']);
                        }
                    }
                }

            }
        }
        else{
            echo json_encode(
                array(
                    "status"=> "failed", 
                    "message"=> "Failed to get the data"
                )
            ); 
        }

        $select_stmt->close();
        $pdf->Output('D', "filled_metrology_".$_GET['file']."_form.pdf");
    }
    else if($file == 'ATE' && $validator == 'DE METROLOGY'){
        $fillFile = $deFormPrefix.'ATE.pdf';

        $pdf = new PDFWithEllipse();
        $pageCount = $pdf->setSourceFile($fillFile);

        $select_stmt = $db->prepare("SELECT * FROM stamping A LEFT JOIN stamping_ext B ON A.id = B.stamp_id WHERE A.id = ?");
        // Check if the statement is prepared successfully
        if ($select_stmt) {
            // Bind variables to the prepared statement
            $select_stmt->bind_param('s', $id); // 'i' indicates the type of $id (integer)
            $select_stmt->execute();
            $result = $select_stmt->get_result();
            $message = '';

            if ($res = $result->fetch_assoc()) {
                $branch = null;
                $address1 = null;
                $address2 = null;
                $address3 = null;
                $address4 = null;
                $address5 = null;
                $pic = null;
                $pic_phone = null;

                if($res['branch'] != null && $res['branch'] != ''){
                    $branch = $res['branch'];
                    $branchQuery = "SELECT * FROM branches WHERE id = $branch";
                    $branchDetail = mysqli_query($db, $branchQuery);
                    $branchRow = mysqli_fetch_assoc($branchDetail);
                    
                    if(!empty($branchRow)){
                        $address1 = $branchRow['address'];
                        $address2 = $branchRow['address2'];
                        $address3 = $branchRow['address3'];
                        $address4 = $branchRow['address4'];
                        $address5 = $branchRow['address5'];
                        $pic = $branchRow['pic'];
                        $pic_phone = $branchRow['pic_contact'];
                    }
                }

                $capacityValue = null;
                $capacityDivision = null;
                $capacity = $res['capacity'];
                if($capacity != null && $capacity != ''){
                    $capacityQuery = "SELECT * FROM capacity WHERE id = $capacity";
                    $capacityDetail = mysqli_query($db, $capacityQuery);
                    $capacityRow = mysqli_fetch_assoc($capacityDetail);

                    if(!empty($capacityRow)){
                        $capacityValue = $capacityRow['capacity'] . searchUnitNameById($capacityRow['units'], $db);
                        $capacityDivision = $capacityRow['division'] . searchUnitNameById($capacityRow['division_unit'], $db);
                    }
                }

                if ($status == 'Complete'){
                    $actualPrintDate = date("d/m/Y", strtotime($res['stamping_date']));
                }

                for ($pageNo = 1; $pageNo <= $pageCount; $pageNo++) {
                    $templateId = $pdf->importPage($pageNo);
                    $size = $pdf->getTemplateSize($templateId);
                    $pdf->AddPage($size['orientation'], [$size['width'], $size['height']]);
                    $pdf->useTemplate($templateId);
                
                    // Fill in the fields for the current page
                    $pdf->SetFont('Arial', '', 10);
                    
                    // Example field placements for each page (you'll adjust these according to your PDF)
                    if ($pageNo == 1) {
                        // Fill in the fields at the appropriate positions
                        $pdf->SetXY(58, 61); 
                        $pdf->Write(0, $actualPrintDate);

                        $pdf->Image($tickImage, 75.355, 76.048, 6); // Adjust for Kegunaan Alat

                        $pdf->SetXY(134.471, 71.272-2); // Adjust for Jenama
                        $pdf->Write(0, searchBrandNameById($res['brand'], $db)); 
                        
                        $pdf->SetXY(145.686, 81.048-2); // Adjust for nama pembuat
                        $pdf->Write(0, searchCountryNameById($res['make_in'], $db)); 

                        $pdf->SetXY(19.668, 112.668-2); // Adjust for Customer Name
                        $pdf->SetFont('Arial', 'B', 10);
                        $pdf->Write(0, searchCustNameById($res['customers'], $db));
                        $pdf->SetFont('Arial', '', 10);

                        $pdf->SetXY(19.668, 118.725-2); // Adjust for {3. Alamat Pemilik Address 1 & 2}
                        $pdf->Write(0, $address1. ' ' .$address2);

                        $pdf->SetXY(19.668, 124.738-2); // Adjust for {3. Alamat Pemilik Address 3}
                        $pdf->Write(0, $address3);
                        
                        $pdf->SetXY(19.668 , 130.795-2); // Adjust for {3. Alamat Pemilik Address 4}
                        $pdf->Write(0, $address4);

                        $pdf->SetXY(19.668 , 136.795-2); // Adjust for {3. Alamat Pemilik Address 5}
                        $pdf->Write(0, $address5);

                        $pdf->SetXY(14.982, 151.965-2); // Adjust for {Company_Name}
                        $pdf->Write(0, $compname);

                        $pdf->SetFillColor(255, 255, 255);  // cover up unneccesary text
                        $pdf->Rect(137.949, 91.843-3, 40, 5, 'F');

                        $pdf->SetXY(137.949, 91.843-1); // Adjust for {jenis_alat}
                        $pdf->Write(0, searchJenisAlatNameByid($res['jenis_alat'], $db).' - '. searchMachineNameById($res['machine_type'], $db));

                        $pdf->SetXY(137.694, 101.843-2); // Adjust for {Model}
                        $pdf->Write(0, searchModelNameById($res['model'], $db));

                        $pdf->SetXY(14.982, 170.931-2); // Adjust for {No_Lesen}
                        $pdf->Write(0, $compcert);

                        $pdf->SetXY(133.541, 112.668-2); // Adjust for {No_Siri}
                        $pdf->Write(0, $res['serial_no']);

                        if ($res['class'] == 'II'){
                            $pdf->Image($tickImage, 129.422+12, 123.891, 12);
                        }else{
                            $pdf->Image($tickImage, 175.3, 123.891, 12);
                        }
                        
                        $pdf->SetFont('Arial', '', 10);

                        $pdf->SetXY(141.878, 146.418-2); // Adjust for {Had_Terima}
                        $pdf->Write(0, $capacityValue);

                        $pdf->SetFillColor(255, 255, 255);  // cover up unneccesary text
                        $pdf->Rect(167.830, 146.418-3, 10, 5, 'F');

                        // $pdf->SetXY(143.677+2, 106.795-2); // Adjust for {Senggatan}
                        // $pdf->Write(0, $capacityDivision);

                        $pdf->SetFillColor(255, 255, 255);  // cover up unneccesary text
                        $pdf->Rect(173.019, 106.795-2, 40, 10, 'F');

                        $pdf->SetXY(14.982, 187.694-2); // Adjust for {no_daftar}
                        $pdf->Write(0, $noDaftarSyarikat);

                        // Adjust for {Keadaan Alat}
                        if ($res['stamping_type'] == 'NEW'){
                            $pdf->Image($tickImage, 132.101+10, 169.677, 6); 
                        }elseif ($res['stamping_type'] == 'RENEWAL'){
                            $pdf->Image($tickImage, 166.035+10, 169.677, 6);
                        }

                        if (isset($companySignature) && $companySignature!=null && $companySignature!=""){
                            $pdf->Image($companySignature, 29.648, 199.637, 35.5);  // Adjust for company signature
                        }

                        if ($res['stamping_type'] == 'RENEWAL'){
                            $pdf->SetXY(131.982, 191.832-2); // Adjust for {tarikh}
                            if (!empty($res['last_year_stamping_date'])){
                                $pdf->Write(0, date("d/m/Y", strtotime($res['last_year_stamping_date']))); 
                            } 

                            $pdf->SetXY(138.459, 200.228-2); // Adjust for {Cawangan}
                            $pdf->Write(0, searchStateNameById($res['cawangan'], $db));

                            $pdf->SetXY(150.004, 208.609-2); // Adjust for {no_penentusahan}
                            $pdf->Write(0, $res['no_daftar_lama']);
                        }
                        
                    }
                }

            }
        }
        else{
            echo json_encode(
                array(
                    "status"=> "failed", 
                    "message"=> "Failed to get the data"
                )
            ); 
        }

        $select_stmt->close();
        $pdf->Output('D', "filled_".$deFormName."_".$_GET['file']."_form.pdf");
    }
    else if($file == 'BTU' && $validator == 'METROLOGY'){
        $fillFile = 'forms/Metrology/BU_FORM.pdf';

        $pdf = new PDFWithEllipse();

        $pageCount = $pdf->setSourceFile($fillFile);

        $select_stmt = $db->prepare("SELECT * FROM stamping A LEFT JOIN stamping_ext B ON A.id = B.stamp_id WHERE A.id = ?");
        // Check if the statement is prepared successfully
        if ($select_stmt) {
            // Bind variables to the prepared statement
            $select_stmt->bind_param('s', $id); // 'i' indicates the type of $id (integer)
            $select_stmt->execute();
            $result = $select_stmt->get_result();
            $message = '';

            if ($res = $result->fetch_assoc()) {
                $branch = null;
                $address1 = null;
                $address2 = null;
                $address3 = null;
                $address4 = null;
                $address5 = null;
                $pic = null;
                $pic_phone = null;

                if($res['branch'] != null && $res['branch'] != ''){
                    $branch = $res['branch'];
                    $branchQuery = "SELECT * FROM branches WHERE id = $branch";
                    $branchDetail = mysqli_query($db, $branchQuery);
                    $branchRow = mysqli_fetch_assoc($branchDetail);
                    
                    if(!empty($branchRow)){
                        $address1 = $branchRow['address'];
                        $address2 = $branchRow['address2'];
                        $address3 = $branchRow['address3'];
                        $address4 = $branchRow['address4'];
                        $address5 = $branchRow['address5'];
                        $pic = $branchRow['pic'];
                        $pic_phone = $branchRow['pic_contact'];
                    }
                }

                $capacityValue = null;
                $capacityDivision = null;
                $capacity = $res['capacity'];
                if($capacity != null && $capacity != ''){
                    $capacityQuery = "SELECT * FROM capacity WHERE id = $capacity";
                    $capacityDetail = mysqli_query($db, $capacityQuery);
                    $capacityRow = mysqli_fetch_assoc($capacityDetail);

                    if(!empty($capacityRow)){
                        $capacityValue = $capacityRow['capacity'] . searchUnitNameById($capacityRow['units'], $db);
                        $capacityDivision = $capacityRow['division'] . searchUnitNameById($capacityRow['division_unit'], $db);
                    }
                }

                if ($status == 'Complete'){
                    $actualPrintDate = date("d/m/Y", strtotime($res['stamping_date']));
                }

                for ($pageNo = 1; $pageNo <= $pageCount; $pageNo++) {
                    $templateId = $pdf->importPage($pageNo);
                    $size = $pdf->getTemplateSize($templateId);
                    $pdf->AddPage($size['orientation'], [$size['width'], $size['height']]);
                    $pdf->useTemplate($templateId);
                    $pdf->SetMargins(0, 0, 0); // Remove all margins
                
                    // Fill in the fields for the current page
                    $pdf->SetFont('Arial', '', 10);
                    
                    // Example field placements for each page (you'll adjust these according to your PDF)
                    if ($pageNo == 1) {
                        // Fill in the fields at the appropriate positions
                        $pdf->SetXY(18, 68); 
                        $pdf->Write(0, $actualPrintDate);

                        $pdf->Image($tickImage, 88, 89, 6); 

                        $pdf->SetXY(135.902, 81.823-2); // Adjust for nama pembuat
                        $pdf->Write(0, searchCountryNameById($res['make_in'], $db)); 

                        $pdf->SetXY(124.182, 70.241-2); // Adjust for Jenama
                        $pdf->Write(0, searchBrandNameById($res['brand'], $db)); 

                        $pdf->SetXY(17.282, 124.716-2); // Adjust for Customer Name
                        $pdf->SetFont('Arial', 'B', 10);
                        $pdf->Write(0, searchCustNameById($res['customers'], $db));
                        $pdf->SetFont('Arial', '', 10);

                        $pdf->SetXY(17.282, 133.307-2); // Adjust for {3. Alamat Pemilik Address 1}
                        $pdf->Write(0, $address1);

                        $pdf->SetXY(17.282, 142.080-2); // Adjust for {3. Alamat Pemilik Address 2}
                        $pdf->Write(0, $address2);
                        
                        $pdf->SetXY(17.282, 149.871-2); // Adjust for {3. Alamat Pemilik Address 3}
                        $pdf->Write(0, $address3);
                        
                        $pdf->SetXY(17.282, 154.871-2); // Adjust for {3. Alamat Pemilik Address 4}
                        $pdf->Write(0, $address4);
                        
                        $pdf->SetXY(17.282, 159.871-2); // Adjust for {3. Alamat Pemilik Address 4}
                        $pdf->Write(0, $address5);

                        $pdf->SetXY(17.282, 166.599-2); // Adjust for {Company_Name}
                        $pdf->Write(0, $compname);

                        $pdf->SetXY(17.282, 179-2); // Adjust for {No_Lesen}
                        $pdf->Write(0, $compcert);

                        $pdf->SetXY(17.282, 191.873-2); // Adjust for {no_daftar}
                        $pdf->Write(0, $noDaftarSyarikat);

                        $pdf->SetXY(153.197, 162.163-2); // Adjust for {Penandaan Batu Ujian}
                        $pdf->Write(0, $res['penandaan_batu_ujian']);

                        $pdf->SetXY(131.197, 170.163-2); // Adjust for {Nilai Jangkaan}
                        $pdf->Write(0, searchCapacityNameById($capacity,$db));

                        $pdf->SetFillColor(255, 255, 255);  // cover up unneccesary text
                        $pdf->Rect(177.350, 170.163-4, 20, 7, 'F');

                        # Adjust for {Alat Type}
                        if ($res['batu_ujian'] == 'BESI_TUANGAN'){
                            $pdf->Image($tickImage, 148.238+22, 108.866-6, 6);
                        }elseif ($res['batu_ujian'] == 'TEMBAGA'){
                            $pdf->Image($tickImage, 148.238+22, 121.516-6, 6);
                        }elseif ($res['batu_ujian'] == 'NIKARAT'){
                            $pdf->Image($tickImage, 148.238+22, 133.995-6, 6);
                        }elseif ($res['batu_ujian'] == 'OTHER'){
                            $pdf->SetXY(128.526, 146.034-2); // Adjust for {Nilai Jangkaan}
                            $pdf->Write(0, $res['batu_ujian_lain']);                                 
                            $pdf->Image($tickImage, 148.238+22, 146.034-4, 6);
                        }

                        // Adjust for {Keadaan Alat}
                        if ($res['stamping_type'] == 'NEW'){
                            $pdf->Image($tickImage, 119.989+12, 187.292-5, 6); 
                        }elseif ($res['stamping_type'] == 'RENEWAL'){
                            $pdf->Image($tickImage, 158.178+12, 187.292-5, 6);
                        }

                        if (isset($companySignature) && $companySignature!=null && $companySignature!=""){
                            $pdf->Image($companySignature, 24.644, 215.922-4, 40.6);  // Adjust for company signature
                        }

                        if ($res['stamping_type'] == 'RENEWAL'){
                            $pdf->SetXY(140.188, 215.438-2); // Adjust for {tarikh}
                            if (!empty($res['last_year_stamping_date'])){
                                $pdf->Write(0, date("d/m/Y", strtotime($res['last_year_stamping_date']))); 
                            } 

                            $pdf->SetXY(140.188, 224.002-2); // Adjust for {Cawangan}
                            $pdf->Write(0, searchStateNameById($res['cawangan'], $db));

                            $pdf->SetXY(118.188, 236.567-2); // Adjust for {no_penentusahan}
                            $pdf->Write(0, $res['no_daftar_lama']);
                        }
                    }
                }

            }
        }
        else{
            echo json_encode(
                array(
                    "status"=> "failed", 
                    "message"=> "Failed to get the data"
                )
            ); 
        }

        $select_stmt->close();
        $pdf->Output('D', "filled_metrology_".$_GET['file']."_form.pdf");
    }
    else if($file == 'BTU' && $validator == 'DE METROLOGY'){
        $fillFile = $deFormPrefix.'BTU.pdf';

        $pdf = new PDFWithEllipse();
        $pageCount = $pdf->setSourceFile($fillFile);

        $select_stmt = $db->prepare("SELECT * FROM stamping A LEFT JOIN stamping_ext B ON A.id = B.stamp_id WHERE A.id = ?");
        // Check if the statement is prepared successfully
        if ($select_stmt) {
            // Bind variables to the prepared statement
            $select_stmt->bind_param('s', $id); // 'i' indicates the type of $id (integer)
            $select_stmt->execute();
            $result = $select_stmt->get_result();
            $message = '';

            if ($res = $result->fetch_assoc()) {
                $branch = null;
                $address1 = null;
                $address2 = null;
                $address3 = null;
                $address4 = null;
                $address5 = null;
                $pic = null;
                $pic_phone = null;

                if($res['branch'] != null && $res['branch'] != ''){
                    $branch = $res['branch'];
                    $branchQuery = "SELECT * FROM branches WHERE id = $branch";
                    $branchDetail = mysqli_query($db, $branchQuery);
                    $branchRow = mysqli_fetch_assoc($branchDetail);
                    
                    if(!empty($branchRow)){
                        $address1 = $branchRow['address'];
                        $address2 = $branchRow['address2'];
                        $address3 = $branchRow['address3'];
                        $address4 = $branchRow['address4'];
                        $address5 = $branchRow['address5'];
                        $pic = $branchRow['pic'];
                        $pic_phone = $branchRow['pic_contact'];
                    }
                }

                $capacityValue = null;
                $capacityDivision = null;
                $capacity = $res['capacity'];
                if($capacity != null && $capacity != ''){
                    $capacityQuery = "SELECT * FROM capacity WHERE id = $capacity";
                    $capacityDetail = mysqli_query($db, $capacityQuery);
                    $capacityRow = mysqli_fetch_assoc($capacityDetail);

                    if(!empty($capacityRow)){
                        $capacityValue = $capacityRow['capacity'] . searchUnitNameById($capacityRow['units'], $db);
                        $capacityDivision = $capacityRow['division'] . searchUnitNameById($capacityRow['division_unit'], $db);
                    }
                }

                if ($status == 'Complete'){
                    $actualPrintDate = date("d/m/Y", strtotime($res['stamping_date']));
                }

                for ($pageNo = 1; $pageNo <= $pageCount; $pageNo++) {
                    $templateId = $pdf->importPage($pageNo);
                    $size = $pdf->getTemplateSize($templateId);
                    $pdf->AddPage($size['orientation'], [$size['width'], $size['height']]);
                    $pdf->useTemplate($templateId);
                
                    // Fill in the fields for the current page
                    $pdf->SetFont('Arial', '', 10);
                    
                    // Example field placements for each page (you'll adjust these according to your PDF)
                    if ($pageNo == 1) {
                        // Fill in the fields at the appropriate positions
                        $pdf->SetXY(60, 53); 
                        $pdf->Write(0, $actualPrintDate);

                        $pdf->Image($tickImage, 57.395+12, 73.823-5, 6); 

                        $pdf->SetXY(153.902, 73.823-2); // Adjust for nama pembuat
                        $pdf->Write(0, searchCountryNameById($res['make_in'], $db)); 

                        $pdf->SetXY(142.182, 64.241-2); // Adjust for Jenama
                        $pdf->Write(0, searchBrandNameById($res['brand'], $db)); 

                        $pdf->SetXY(19.282, 102.516-2); // Adjust for Customer Name
                        $pdf->SetFont('Arial', 'B', 10);
                        $pdf->Write(0, searchCustNameById($res['customers'], $db));
                        $pdf->SetFont('Arial', '', 10);

                        $pdf->SetXY(19.282, 107.307-2); // Adjust for {3. Alamat Pemilik Address 1}
                        $pdf->Write(0, $address1);

                        $pdf->SetXY(19.282, 112.080-2); // Adjust for {3. Alamat Pemilik Address 2}
                        $pdf->Write(0, $address2);
                        
                        $pdf->SetXY(19.282, 116.871-2); // Adjust for {3. Alamat Pemilik Address 3 & 4}
                        $pdf->Write(0, $address3 . ' ' . $address4);
                        
                        $pdf->SetXY(19.282, 121.871-2); // Adjust for {3. Alamat Pemilik Address 5}
                        $pdf->Write(0, $address5);
                        
                        $pdf->SetXY(19.282, 136.599-2); // Adjust for {Company_Name}
                        $pdf->Write(0, $compname);

                        $pdf->SetXY(19.282, 155.728-2); // Adjust for {No_Lesen}
                        $pdf->Write(0, $compcert);

                        $pdf->SetXY(175.204, 136.599-2); // Adjust for {Penandaan Batu Ujian}
                        $pdf->Write(0, $res['penandaan_batu_ujian']);

                        $pdf->SetXY(149.197, 146.163-2); // Adjust for {Nilai Jangkaan}
                        $pdf->Write(0, searchCapacityNameById($capacity,$db));

                        $pdf->SetFillColor(255, 255, 255);  // cover up unneccesary text
                        $pdf->Rect(185.350, 146.163-4, 30, 7, 'F');

                        # Adjust for {Alat Type}
                        if ($res['batu_ujian'] == 'BESI_TUANGAN'){
                            $pdf->Image($tickImage, 154.238+22, 92.866-5, 6);
                        }elseif ($res['batu_ujian'] == 'TEMBAGA'){
                            $pdf->Image($tickImage, 154.238+22, 102.516-5, 6);
                        }elseif ($res['batu_ujian'] == 'NIKARAT'){
                            $pdf->Image($tickImage, 154.238+22, 111.995-5, 6);
                        }elseif ($res['batu_ujian'] == 'OTHER'){
                            $pdf->SetXY(135.526, 127.034-2); // Adjust for {Nilai Jangkaan}
                            $pdf->Write(0, $res['batu_ujian_lain']);                                 
                            $pdf->Image($tickImage, 154.238+22, 127.034-5, 6);
                        }
                         
                        $pdf->SetXY(19.282, 174.873-2); // Adjust for {no_daftar}
                        $pdf->Write(0, $noDaftarSyarikat);

                        // Adjust for {Keadaan Alat}
                        if ($res['stamping_type'] == 'NEW'){
                            $pdf->Image($tickImage, 127.989+12, 165.292-5, 6); 
                        }elseif ($res['stamping_type'] == 'RENEWAL'){
                            $pdf->Image($tickImage, 164.178+12, 165.292-5, 6);
                        }

                        if (isset($companySignature) && $companySignature!=null && $companySignature!=""){
                            $pdf->Image($companySignature, 21.644, 196.922-4, 40.6);  // Adjust for company signature
                        }

                        if ($res['stamping_type'] == 'RENEWAL'){
                            $pdf->SetXY(148.188, 184.438-2); // Adjust for {tarikh}
                            if (!empty($res['last_year_stamping_date'])){
                                $pdf->Write(0, date("d/m/Y", strtotime($res['last_year_stamping_date']))); 
                            } 

                            $pdf->SetXY(155.596, 194.002-2); // Adjust for {Cawangan}
                            $pdf->Write(0, searchStateNameById($res['cawangan'], $db));

                            $pdf->SetXY(168.805, 203.567-2); // Adjust for {no_penentusahan}
                            $pdf->Write(0, $res['no_daftar_lama']);
                        }
                    }
                }

            }
        }
        else{
            echo json_encode(
                array(
                    "status"=> "failed", 
                    "message"=> "Failed to get the data"
                )
            ); 
        }

        $select_stmt->close();
        $pdf->Output('D', "filled_".$deFormName."_".$_GET['file']."_form.pdf");
    }
    else if(str_contains($file, 'ATN') && $validator == 'METROLOGY'){
        $fillFile = 'forms/Metrology/ATN_FORM.pdf';

        $pdf = new PDFWithEllipse();
        $pageCount = $pdf->setSourceFile($fillFile);

        $select_stmt = $db->prepare("SELECT * FROM stamping A LEFT JOIN stamping_ext B ON A.id = B.stamp_id WHERE A.id = ?");
        // Check if the statement is prepared successfully
        if ($select_stmt) {
            // Bind variables to the prepared statement
            $select_stmt->bind_param('s', $id); // 'i' indicates the type of $id (integer)
            $select_stmt->execute();
            $result = $select_stmt->get_result();
            $message = '';

            if ($res = $result->fetch_assoc()) {
                $branch = null;
                $address1 = null;
                $address2 = null;
                $address3 = null;
                $address4 = null;
                $address5 = null;
                $pic = null;
                $pic_phone = null;

                if($res['branch'] != null && $res['branch'] != ''){
                    $branch = $res['branch'];
                    $branchQuery = "SELECT * FROM branches WHERE id = $branch";
                    $branchDetail = mysqli_query($db, $branchQuery);
                    $branchRow = mysqli_fetch_assoc($branchDetail);
                    
                    if(!empty($branchRow)){
                        $address1 = $branchRow['address'];
                        $address2 = $branchRow['address2'];
                        $address3 = $branchRow['address3'];
                        $address4 = $branchRow['address4'];
                        $address5 = $branchRow['address5'];
                        $pic = $branchRow['pic'];
                        $pic_phone = $branchRow['pic_contact'];
                    }
                }

                $capacityValue = null;
                $capacityDivision = null;
                $capacity = $res['capacity'];
                if($capacity != null && $capacity != ''){
                    $capacityQuery = "SELECT * FROM capacity WHERE id = $capacity";
                    $capacityDetail = mysqli_query($db, $capacityQuery);
                    $capacityRow = mysqli_fetch_assoc($capacityDetail);

                    if(!empty($capacityRow)){
                        $capacityValue = $capacityRow['capacity'] . searchUnitNameById($capacityRow['units'], $db);
                        $capacityDivision = $capacityRow['division'] . searchUnitNameById($capacityRow['division_unit'], $db);
                    }
                }

                if ($status == 'Complete'){
                    $actualPrintDate = date("d/m/Y", strtotime($res['stamping_date']));
                }

                for ($pageNo = 1; $pageNo <= $pageCount; $pageNo++) {
                    $templateId = $pdf->importPage($pageNo);
                    $size = $pdf->getTemplateSize($templateId);
                    $pdf->AddPage($size['orientation'], [$size['width'], $size['height']]);
                    $pdf->useTemplate($templateId);
                
                    // Fill in the fields for the current page
                    $pdf->SetFont('Arial', '', 10);
                    
                    // Example field placements for each page (you'll adjust these according to your PDF)
                    if ($pageNo == 1) {
                        // Fill in the fields at the appropriate positions
                        $pdf->SetXY(60, 49); 
                        $pdf->Write(0, $actualPrintDate);

                        $pdf->SetXY(120.635, 59.669-2); // Adjust for Jenama
                        $pdf->Write(0, searchBrandNameById($res['brand'], $db)); 

                        $pdf->SetXY(125.635, 68.669-2); // Adjust for nama pembuat
                        $pdf->Write(0, searchCountryNameById($res['make_in'], $db)); 

                        $pdf->SetFont('Arial', 'B', 10);
                        $pdf->SetXY(8.648, 99.063-2); // Adjust for Customer Name
                        $pdf->Write(0, searchCustNameById($res['customers'], $db));
                        $pdf->SetFont('Arial', '', 10);

                        $pdf->SetXY(8.648, 103.133-2); // Adjust for {3. Alamat Pemilik Address 1}
                        $pdf->Write(0, $address1);

                        $pdf->SetXY(8.648, 107.588-2); // Adjust for {3. Alamat Pemilik Address 2}
                        $pdf->Write(0, $address2);
                        
                        $pdf->SetXY(8.648, 112.258-2); // Adjust for {3. Alamat Pemilik Address 3}
                        $pdf->Write(0, $address3);
                        
                        $pdf->SetXY(8.648, 116.258-2); // Adjust for {3. Alamat Pemilik Address 4}
                        $pdf->Write(0, $address4);
                        
                        $pdf->SetXY(8.648, 121.258-2); // Adjust for {3. Alamat Pemilik Address 4}
                        $pdf->Write(0, $address5);

                        $pdf->SetXY(27.648, 137.490); // Adjust for {Company_Name}
                        $pdf->Write(0, $compname);

                        $pdf->SetXY(33.648, 143); // Adjust for {No_Lesen}
                        $pdf->Write(0, $compcert);

                        // Adjust for {Jenis_Alat}
                        if ($res['alat_type'] == 'PEDESTAL'){
                            $pdf->Image($tickImage, 128.118+10, 121.637-3, 6); 
                        }elseif ($res['alat_type'] == 'SUSPENDED'){
                            $pdf->Image($tickImage, 182.141+10, 121.637-3, 6);
                        }

                        // Adjust for {Bentuk_Dulang}
                        if ($res['bentuk_dulang'] == 'MANGKUK'){
                            $pdf->Image($tickImage, 128.118+10, 183.637-4, 6); 
                        }elseif ($res['bentuk_dulang'] == 'NON-MANGKUK'){
                            $pdf->Image($tickImage, 182.141+10, 183.637-4, 6);
                        }

                        $pdf->SetXY(120.118, 192.637); // Adjust for {Had_Terima}
                        $pdf->Write(0, $capacityValue);

                        $pdf->SetXY(182.141, 192.637); // Adjust for {Senggatan}
                        $pdf->Write(0, $capacityDivision);

                        // Adjust for {Keadaan Alat}
                        if ($res['stamping_type'] == 'NEW'){
                            $pdf->Image($tickImage, 128.118+10, 208.637-4, 6); 
                        }elseif ($res['stamping_type'] == 'RENEWAL'){
                            $pdf->Image($tickImage, 182.141+10, 208.637-4, 6);
                        }

                        if (isset($companySignature) && $companySignature!=null && $companySignature!=""){
                            $pdf->Image($companySignature, 17.648, 182.637, 40.6);  // Adjust for company signature
                        }

                        if ($res['stamping_type'] == 'RENEWAL'){
                            $pdf->SetXY(112.243 , 228.902-2); // Adjust for {tarikh}
                            if (!empty($res['last_year_stamping_date'])){
                                $pdf->Write(0, date("d/m/Y", strtotime($res['last_year_stamping_date']))); 
                            } 

                            $state = explode(" ", searchStateNameById($res['cawangan'], $db));
                            if (count($state) > 1){
                                $pdf->SetXY(182.582 , 225.027-2); // Adjust for {Cawangan}
                                $pdf->Write(0, $state[0]);

                                $pdf->SetXY(182.582 , 229.027-2); // Adjust for {Cawangan}
                                $pdf->Write(0, $state[1]);
                            }else{
                                $pdf->SetXY(182.582 , 229.027-2); // Adjust for {Cawangan}
                                $pdf->Write(0, $state[0]);
                            }

                            $pdf->SetFont('Arial', '', 10);
                            $pdf->SetXY(134.884 , 233.153-2); // Adjust for {no_penentusahan}
                            $pdf->Write(0, $res['no_daftar_lama']);
                        }
                    }
                }

            }
        }
        else{
            echo json_encode(
                array(
                    "status"=> "failed", 
                    "message"=> "Failed to get the data"
                )
            ); 
        }

        $select_stmt->close();
        $pdf->Output('D', "filled_metrology_".$_GET['file']."_form.pdf");
    }
    else if(str_contains($file, 'ATN') && $validator == 'DE METROLOGY'){
        $fillFile = $deFormPrefix.'ATN.pdf';

        $pdf = new PDFWithEllipse();
        $pageCount = $pdf->setSourceFile($fillFile);

        $select_stmt = $db->prepare("SELECT * FROM stamping A LEFT JOIN stamping_ext B ON A.id = B.stamp_id WHERE A.id = ?");
        // Check if the statement is prepared successfully
        if ($select_stmt) {
            // Bind variables to the prepared statement
            $select_stmt->bind_param('s', $id); // 'i' indicates the type of $id (integer)
            $select_stmt->execute();
            $result = $select_stmt->get_result();
            $message = '';

            if ($res = $result->fetch_assoc()) {
                $branch = null;
                $address1 = null;
                $address2 = null;
                $address3 = null;
                $address4 = null;
                $address5 = null;
                $pic = null;
                $pic_phone = null;

                if($res['branch'] != null && $res['branch'] != ''){
                    $branch = $res['branch'];
                    $branchQuery = "SELECT * FROM branches WHERE id = $branch";
                    $branchDetail = mysqli_query($db, $branchQuery);
                    $branchRow = mysqli_fetch_assoc($branchDetail);
                    
                    if(!empty($branchRow)){
                        $address1 = $branchRow['address'];
                        $address2 = $branchRow['address2'];
                        $address3 = $branchRow['address3'];
                        $address4 = $branchRow['address4'];
                        $address5 = $branchRow['address5'];
                        $pic = $branchRow['pic'];
                        $pic_phone = $branchRow['pic_contact'];
                    }
                }

                $capacityValue = null;
                $capacityDivision = null;
                $capacity = $res['capacity'];
                if($capacity != null && $capacity != ''){
                    $capacityQuery = "SELECT * FROM capacity WHERE id = $capacity";
                    $capacityDetail = mysqli_query($db, $capacityQuery);
                    $capacityRow = mysqli_fetch_assoc($capacityDetail);

                    if(!empty($capacityRow)){
                        $capacityValue = $capacityRow['capacity'] . searchUnitNameById($capacityRow['units'], $db);
                        $capacityDivision = $capacityRow['division'] . searchUnitNameById($capacityRow['division_unit'], $db);
                    }
                }

                if ($status == 'Complete'){
                    $actualPrintDate = date("d/m/Y", strtotime($res['stamping_date']));
                }

                for ($pageNo = 1; $pageNo <= $pageCount; $pageNo++) {
                    $templateId = $pdf->importPage($pageNo);
                    $size = $pdf->getTemplateSize($templateId);
                    $pdf->AddPage($size['orientation'], [$size['width'], $size['height']]);
                    $pdf->useTemplate($templateId);
                
                    // Fill in the fields for the current page
                    $pdf->SetFont('Arial', '', 10);
                    
                    // Example field placements for each page (you'll adjust these according to your PDF)
                    if ($pageNo == 1) {
                        // Fill in the fields at the appropriate positions
                        $pdf->SetXY(53, 43); 
                        $pdf->Write(0, $actualPrintDate);

                        $pdf->SetFillColor(255, 255, 255);  // cover up unneccesary text
                        $pdf->Rect(121.068, 50.067-3, 200.852-121.068, 81.911-50.067, 'F');  
                        
                        $pdf->SetXY(121.068, 50.067-1); // Adjust for Jenama
                        $pdf->Write(0, searchBrandNameById($res['brand'], $db)); 

                        $pdf->Image($tickImage, 49.343+10, 69.911-3, 6); 
                        
                        $pdf->SetFillColor(255, 255, 255);  // cover up unneccesary text
                        $pdf->Rect(136.829, 87.915-3, 60, 20, 'F');  

                        $pdf->SetXY(134.829, 87.915-1); // Adjust for nama pembuat
                        $pdf->Write(0, searchCountryNameById($res['make_in'], $db)); 

                        $pdf->SetFont('Arial', 'B', 10);
                        $pdf->SetXY(9.147, 107.211-2); // Adjust for Customer Name
                        $pdf->Write(0, searchCustNameById($res['customers'], $db));
                        $pdf->SetFont('Arial', '', 10);

                        $pdf->SetXY(9.147, 113.309-2); // Adjust for {3. Alamat Pemilik Address 1}
                        $pdf->Write(0, $address1);

                        $pdf->SetXY(9.147, 119.407-2); // Adjust for {3. Alamat Pemilik Address 2}
                        $pdf->Write(0, $address2);

                        $pdf->SetXY(9.147, 125.505-2); // Adjust for {3. Alamat Pemilik Address 3}
                        $pdf->Write(0, $address3);
                        
                        $pdf->SetXY(9.147, 131.603-2); // Adjust for {3. Alamat Pemilik Address 4}
                        $pdf->Write(0, $address4);
                        
                        $pdf->SetXY(9.147, 136.603-2); // Adjust for {3. Alamat Pemilik Address 5}
                        $pdf->Write(0, $address5);

                        $pdf->SetXY(19.902, 150.398-2); // Adjust for {Company_Name}
                        $pdf->Write(0, $compname);

                        $pdf->SetXY(26.198, 156.496-2); // Adjust for {No_Lesen}
                        $pdf->Write(0, $compcert);

                        // Adjust for {Jenis_Alat}
                        if ($res['alat_type'] == 'PEDESTAL'){
                            $pdf->Image($tickImage, 130.118+10, 126.637-4, 6); 
                        }elseif ($res['alat_type'] == 'SUSPENDED'){
                            $pdf->Image($tickImage, 180.141+10, 126.637-5, 6);
                        }

                        // Adjust for {Bentuk_Dulang}
                        if ($res['bentuk_dulang'] == 'MANGKUK'){
                            $pdf->Image($tickImage, 127.118+14, 173.637-3, 6); 
                        }elseif ($res['bentuk_dulang'] == 'NON-MANGKUK'){
                            $pdf->Image($tickImage, 180.141+10, 173.637-3, 6);
                        }

                        $pdf->SetFillColor(255, 255, 255);  // cover up unneccesary text
                        $pdf->Rect(122.297, 201.535-3, 9, 15, 'F');  

                        $pdf->SetFillColor(255, 255, 255);  // cover up unneccesary text
                        $pdf->Rect(136.829, 201.535-3, 60, 20, 'F');  

                        $pdf->SetXY(136.829, 201.535-1); // Adjust for {Had_Terima}
                        $pdf->Write(0, '('.$capacityValue.')');

                        $pdf->SetFillColor(255, 255, 255);  // cover up unneccesary text
                        $pdf->Rect(120.143, 218.980-3, 5, 15, 'F');  

                        $pdf->SetFillColor(255, 255, 255);  // cover up unneccesary text
                        $pdf->Rect(136.829, 218.980-3, 40, 20, 'F');  

                        $pdf->SetXY(130.829, 218.980-1); // Adjust for {Senggatan}
                        $pdf->Write(0, '('.$capacityDivision.')');

                        // Adjust for {Keadaan Alat}
                        if ($res['stamping_type'] == 'NEW'){
                            $pdf->Image($tickImage, 130.155+11, 245.724-5, 6); 
                        }elseif ($res['stamping_type'] == 'RENEWAL'){
                            $pdf->Image($tickImage, 162.299+11, 245.724-5, 6);
                        }

                        if (isset($companySignature) && $companySignature!=null && $companySignature!=""){
                            $pdf->Image($companySignature, 17.648, 184.637, 40.6);  // Adjust for company signature
                        }

                        if ($res['stamping_type'] == 'RENEWAL'){
                            $pdf->SetXY(24.256, 239.641-2); // Adjust for {tarikh}
                            if (!empty($res['last_year_stamping_date'])){
                                $pdf->Write(0, date("d/m/Y", strtotime($res['last_year_stamping_date']))); 
                            } 

                            $pdf->SetXY(31.583, 245.724-2); // Adjust for {Cawangan}
                            $pdf->Write(0, searchStateNameById($res['cawangan'], $db));

                            $pdf->SetXY(43.051, 251.822-2); // Adjust for {no_penentusahan}
                            $pdf->Write(0, $res['no_daftar_lama']);
                        }
                    }
                }

            }
        }
        else{
            echo json_encode(
                array(
                    "status"=> "failed", 
                    "message"=> "Failed to get the data"
                )
            ); 
        }

        $select_stmt->close();
        $pdf->Output('D', "filled_".$deFormName."_".$_GET['file']."_form.pdf");
    }
    else if($file == 'SLL' && $validator == 'METROLOGY'){
        $fillFile = 'forms/Metrology/ATL_FORM.pdf';

        $pdf = new PDFWithEllipse();

        $pageCount = $pdf->setSourceFile($fillFile);

        $select_stmt = $db->prepare("SELECT * FROM stamping A LEFT JOIN stamping_ext B ON A.id = B.stamp_id WHERE A.id = ?");
        // Check if the statement is prepared successfully
        if ($select_stmt) {
            // Bind variables to the prepared statement
            $select_stmt->bind_param('s', $id); // 'i' indicates the type of $id (integer)
            $select_stmt->execute();
            $result = $select_stmt->get_result();
            $message = '';

            if ($res = $result->fetch_assoc()) {
                $branch = null;
                $address1 = null;
                $address2 = null;
                $address3 = null;
                $address4 = null;
                $address5 = null;
                $pic = null;
                $pic_phone = null;

                if($res['branch'] != null && $res['branch'] != ''){
                    $branch = $res['branch'];
                    $branchQuery = "SELECT * FROM branches WHERE id = $branch";
                    $branchDetail = mysqli_query($db, $branchQuery);
                    $branchRow = mysqli_fetch_assoc($branchDetail);
                    
                    if(!empty($branchRow)){
                        $address1 = $branchRow['address'];
                        $address2 = $branchRow['address2'];
                        $address3 = $branchRow['address3'];
                        $address4 = $branchRow['address4'];
                        $address5 = $branchRow['address5'];
                        $pic = $branchRow['pic'];
                        $pic_phone = $branchRow['pic_contact'];
                    }
                }

                $capacityValue = null;
                $capacityDivision = null;
                $capacity = $res['capacity'];
                if($capacity != null && $capacity != ''){
                    $capacityQuery = "SELECT * FROM capacity WHERE id = $capacity";
                    $capacityDetail = mysqli_query($db, $capacityQuery);
                    $capacityRow = mysqli_fetch_assoc($capacityDetail);

                    if(!empty($capacityRow)){
                        $capacityValue = $capacityRow['capacity'] . searchUnitNameById($capacityRow['units'], $db);
                        $capacityDivision = $capacityRow['division'] . searchUnitNameById($capacityRow['division_unit'], $db);
                    }
                }

                if ($status == 'Complete'){
                    $actualPrintDate = date("d/m/Y", strtotime($res['stamping_date']));
                }

                for ($pageNo = 1; $pageNo <= $pageCount; $pageNo++) {
                    $templateId = $pdf->importPage($pageNo);
                    $size = $pdf->getTemplateSize($templateId);
                    $pdf->AddPage($size['orientation'], [$size['width'], $size['height']]);
                    $pdf->useTemplate($templateId);
                    $pdf->SetMargins(0, 0, 0); // Remove all margins
                
                    // Fill in the fields for the current page
                    $pdf->SetFont('Arial', '', 10);
                    
                    // Example field placements for each page (you'll adjust these according to your PDF)
                    if ($pageNo == 1) {
                        $pdf->SetFont('Arial', 'B', 10);

                        $pdf->SetXY(55.374, 53.063); // Adjust for Customer Name
                        $pdf->Write(0, searchCustNameById($res['customers'], $db));
                        $pdf->SetFont('Arial', '', 8);

                        $pdf->SetXY(55.374, 60.063); // Adjust for {Alamat Pemilik}
                        $pdf->Write(0, $address1 . ' ' . $address2 . ' ' . $address3);

                        $pdf->SetXY(55.374, 64.063); // Adjust for {Alamat Pemilik}
                        $pdf->Write(0, $address4 . ' ' . $address5);

                        $pdf->SetFont('Arial', 'B', 10);
                        $pdf->SetXY(55.374, 68.063); // Adjust for Company Name
                        $pdf->Write(0, $compname);

                        $pdf->SetFont('Arial', '', 8);
                        $pdf->SetXY(55.374, 75.063); // Adjust for Company address
                        $pdf->Write(0, $compaddress);

                        $pdf->SetFont('Arial', '', 10);

                        $pdf->SetXY(30.374, 100.872-2); // Adjust for {jenis_alat}
                        $pdf->Write(0, searchJenisAlatNameByid($res['jenis_alat'], $db).' - '. searchModelNameById($res['model'], $db));

                        $pdf->SetXY(40.374, 85.872-2); // Adjust for {No_Lesen}
                        $pdf->Write(0, $compcert);

                        $pdf->SetXY(115.656, 105.080-2); // Adjust for {Nilai Jangkaan}
                        $pdf->Write(0, searchCapacityNameById($capacity,$db));

                        $pdf->SetFillColor(255, 255, 255);  // cover up unneccesary text
                        $pdf->Rect(160.609, 105.080-2, 10, 7, 'F');

                        $pdf->SetXY(32.158, 107.106); // Adjust for {nama pembuat}
                        $pdf->Write(0, searchCountryNameById($res['make_in'], $db)); 

                        # Adjust for {Keadaan Alat}
                        if ($res['stamping_type'] == 'NEW'){
                            $pdf->Image($tickImage, 116.253+23, 85.946-5, 6);
                        }elseif ($res['stamping_type'] == 'RENEWAL'){
                            $pdf->Image($tickImage, 159.854+23, 85.946-5, 6);
                        }

                        # Adjust for {Alat Type}
                        if ($res['alat_type'] == 'KERAS'){
                            $pdf->Image($tickImage, 116.253+23, 93.946-6, 6);
                        }elseif ($res['alat_type'] == 'LOGAM'){
                            $pdf->Image($tickImage, 159.854+23, 93.946-6, 6);
                        }

                        if ($res['stamping_type'] == 'RENEWAL'){
                            $pdf->SetXY(24.158, 123.106); // Adjust for {tarikh}
                            if (!empty($res['last_year_stamping_date'])){
                                $pdf->Write(0, date("d/m/Y", strtotime($res['last_year_stamping_date']))); 
                            } 

                            $pdf->SetXY(76.255, 123.106); // Adjust for {Cawangan}
                            $pdf->Write(0, searchStateNameById($res['cawangan'], $db));
                            
                            $pdf->SetXY(154.095, 123.106); // Adjust for {no_penentusahan}
                            $pdf->Write(0, $res['no_daftar_lama']);
                        }

                        $questions = json_decode($res['questions'], true);

                        $pdf->SetDrawColor(0, 0, 0); // Black outline
                        $pdf->SetLineWidth(0.5); // Set line width

                        if($questions[0]['answer'] == 'YA'){
                            $pdf->Ellipse(173.736, 147.537, 5, 3, 'D', [200, 255, 200]);
                        }elseif ($questions[0]['answer'] == 'TIDAK'){
                            $pdf->Ellipse(183.736, 147.537, 5, 3, 'D', [200, 255, 200]); 
                        }

                        if($questions[1]['answer'] == 'YA'){
                            $pdf->Ellipse(173.736, 160.537, 5, 3, 'D', [200, 255, 200]);
                        }elseif ($questions[1]['answer'] == 'TIDAK'){
                            $pdf->Ellipse(183.736, 160.537, 5, 3, 'D', [200, 255, 200]); 
                        }

                        if($questions[2]['answer'] == 'YA'){
                            $pdf->Ellipse(173.736, 168.537, 5, 3, 'D', [200, 255, 200]);
                        }elseif ($questions[2]['answer'] == 'TIDAK'){
                            $pdf->Ellipse(183.736, 168.537, 5, 3, 'D', [200, 255, 200]); 
                        }

                        if($questions[3]['answer'] == 'YA'){
                            $pdf->Ellipse(173.736, 180.537, 5, 3, 'D', [200, 255, 200]);
                        }elseif ($questions[3]['answer'] == 'TIDAK'){
                            $pdf->Ellipse(183.736, 180.537, 5, 3, 'D', [200, 255, 200]); 
                        }

                        if($questions[4]['answer'] == 'YA'){
                            $pdf->Ellipse(173.736, 205.537, 5, 3, 'D', [200, 255, 200]);
                        }elseif ($questions[4]['answer'] == 'TIDAK'){
                            $pdf->Ellipse(183.736, 205.537, 5, 3, 'D', [200, 255, 200]); 
                        }

                        if($questions[5]['answer'] == 'YA'){
                            $pdf->Ellipse(173.736, 217.537, 5, 3, 'D', [200, 255, 200]);
                        }elseif ($questions[5]['answer'] == 'TIDAK'){
                            $pdf->Ellipse(183.736, 217.537, 5, 3, 'D', [200, 255, 200]); 
                        }

                        if($questions[6]['answer'] == 'YA'){
                            $pdf->Ellipse(173.736, 229.537, 5, 3, 'D', [200, 255, 200]);
                        }elseif ($questions[6]['answer'] == 'TIDAK'){
                            $pdf->Ellipse(183.736, 229.537, 5, 3, 'D', [200, 255, 200]); 
                        }

                        if($questions[7]['answer'] == 'YA'){
                            $pdf->Ellipse(173.736, 241.537, 5, 3, 'D', [200, 255, 200]);
                        }elseif ($questions[7]['answer'] == 'TIDAK'){
                            $pdf->Ellipse(183.736, 241.537, 5, 3, 'D', [200, 255, 200]); 
                        }
                    }
                }

            }
        }
        else{
            echo json_encode(
                array(
                    "status"=> "failed", 
                    "message"=> "Failed to get the data"
                )
            ); 
        }

        $select_stmt->close();
        $pdf->Output('D', "filled_metrology_".$_GET['file']."_form.pdf");
    }
    else if($file == 'SLL' && $validator == 'DE METROLOGY'){
        $fillFile = $deFormPrefix.'SLL.pdf';

        $pdf = new PDFWithEllipse();
        $pageCount = $pdf->setSourceFile($fillFile);

        $select_stmt = $db->prepare("SELECT * FROM stamping A LEFT JOIN stamping_ext B ON A.id = B.stamp_id WHERE A.id = ?");
        // Check if the statement is prepared successfully
        if ($select_stmt) {
            // Bind variables to the prepared statement
            $select_stmt->bind_param('s', $id); // 'i' indicates the type of $id (integer)
            $select_stmt->execute();
            $result = $select_stmt->get_result();
            $message = '';

            if ($res = $result->fetch_assoc()) {
                $branch = null;
                $address1 = null;
                $address2 = null;
                $address3 = null;
                $address4 = null;
                $address5 = null;
                $pic = null;
                $pic_phone = null;

                if($res['branch'] != null && $res['branch'] != ''){
                    $branch = $res['branch'];
                    $branchQuery = "SELECT * FROM branches WHERE id = $branch";
                    $branchDetail = mysqli_query($db, $branchQuery);
                    $branchRow = mysqli_fetch_assoc($branchDetail);
                    
                    if(!empty($branchRow)){
                        $address1 = $branchRow['address'];
                        $address2 = $branchRow['address2'];
                        $address3 = $branchRow['address3'];
                        $address4 = $branchRow['address4'];
                        $address5 = $branchRow['address5'];
                        $pic = $branchRow['pic'];
                        $pic_phone = $branchRow['pic_contact'];
                    }
                }

                $capacityValue = null;
                $capacityDivision = null;
                $capacity = $res['capacity'];
                if($capacity != null && $capacity != ''){
                    $capacityQuery = "SELECT * FROM capacity WHERE id = $capacity";
                    $capacityDetail = mysqli_query($db, $capacityQuery);
                    $capacityRow = mysqli_fetch_assoc($capacityDetail);

                    if(!empty($capacityRow)){
                        $capacityValue = $capacityRow['capacity'] . searchUnitNameById($capacityRow['units'], $db);
                        $capacityDivision = $capacityRow['division'] . searchUnitNameById($capacityRow['division_unit'], $db);
                    }
                }

                if ($status == 'Complete'){
                    $actualPrintDate = date("d/m/Y", strtotime($res['stamping_date']));
                }

                for ($pageNo = 1; $pageNo <= $pageCount; $pageNo++) {
                    $templateId = $pdf->importPage($pageNo);
                    $size = $pdf->getTemplateSize($templateId);
                    $pdf->AddPage($size['orientation'], [$size['width'], $size['height']]);
                    $pdf->useTemplate($templateId);
                
                    // Fill in the fields for the current page
                    $pdf->SetFont('Arial', '', 10);
                    
                    // Example field placements for each page (you'll adjust these according to your PDF)
                    if ($pageNo == 1) {
                        // Fill in the fields at the appropriate positions
                        $pdf->SetXY(38.411, 104.333-2); // Adjust for nama pembuat
                        $pdf->Write(0, searchCountryNameById($res['make_in'], $db)); 

                        $pdf->SetXY(65.378, 59.201-2); // Adjust for Customer Name
                        $pdf->SetFont('Arial', 'B', 10);
                        $pdf->Write(0, searchCustNameById($res['customers'], $db));
                        $pdf->SetFont('Arial', '', 10);

                        $pdf->SetXY(9.371 , 65.217-2); // Adjust for {3. Alamat Pemilik Address 1 & 2}
                        $pdf->Write(0, $address1 . ' ' . $address2);
                        
                        $pdf->SetXY(9.371, 71.188-2); // Adjust for {3. Alamat Pemilik Address 3 & 4 & 5}
                        $pdf->Write(0, $address3 . ' ' . $address4 . ' ' . $address5);

                        $pdf->SetXY(35.374, 87.872-2); // Adjust for {jenis_alat}
                        $pdf->Write(0, searchJenisAlatNameByid($res['jenis_alat'], $db).' - '. searchModelNameById($res['model'], $db));

                        $pdf->SetXY(43.790, 79.352-2); // Adjust for {No_Lesen}
                        $pdf->Write(0, $compcert);

                        $pdf->SetXY(37.656, 96.080-2); // Adjust for {Nilai Jangkaan}
                        $pdf->Write(0, searchCapacityNameById($capacity,$db));

                        $pdf->SetFillColor(255, 255, 255);  // cover up unneccesary text
                        $pdf->Rect(74.609, 96.080-2, 30, 7, 'F');

                        # Adjust for {Alat Type}
                        if ($res['alat_type'] == 'KERAS'){
                            $pdf->Image($tickImage, 127.253+23, 87.946-5, 6);
                        }elseif ($res['alat_type'] == 'LOGAM'){
                            $pdf->Image($tickImage, 156.854+23, 87.946-5, 6);
                        }

                        // Adjust for {Keadaan Alat}
                        if ($res['stamping_type'] == 'NEW'){
                            $pdf->Image($tickImage, 127.253+23, 81.352-7, 6); 
                        }elseif ($res['stamping_type'] == 'RENEWAL'){
                            $pdf->Image($tickImage, 156.854+23, 81.352-7, 6);
                        }

                        if ($res['stamping_type'] == 'RENEWAL'){
                            $pdf->SetXY(24.158, 119.106-2); // Adjust for {tarikh}
                            if (!empty($res['last_year_stamping_date'])){
                                $pdf->Write(0, date("d/m/Y", strtotime($res['last_year_stamping_date']))); 
                            } 

                            $pdf->SetXY(86.255, 119.106-2); // Adjust for {Cawangan}
                            $pdf->Write(0, searchStateNameById($res['cawangan'], $db));    

                            $pdf->SetXY(171.095, 119.106-2); // Adjust for {no_penentusahan}
                            $pdf->Write(0, $res['no_daftar_lama']);
                        }

                        $questions = json_decode($res['questions'], true);

                        if($questions[0]['answer'] == 'YA'){
                            $pdf->Image($tickImage, 140.736+10, 135.537-5, 6);
                        }elseif ($questions[0]['answer'] == 'TIDAK'){
                            $pdf->Image($tickImage, 170.621+10, 135.537-5, 6);
                        }

                        if($questions[1]['answer'] == 'YA'){
                            $pdf->Image($tickImage, 140.736+10, 156.147-5, 6);
                        }elseif ($questions[1]['answer'] == 'TIDAK'){
                            $pdf->Image($tickImage, 170.621+10, 156.147-5, 6);
                        }

                        if($questions[2]['answer'] == 'YA'){
                            $pdf->Image($tickImage, 140.736+10, 164.326-5, 6);
                        }elseif ($questions[2]['answer'] == 'TIDAK'){
                            $pdf->Image($tickImage, 170.621+10, 164.326-5, 6);
                        }

                        if($questions[3]['answer'] == 'YA'){
                            $pdf->Image($tickImage, 140.736+10, 176.684-5, 6);
                        }elseif ($questions[3]['answer'] == 'TIDAK'){
                            $pdf->Image($tickImage, 170.621+10, 176.684-5, 6);
                        }

                        if($questions[4]['answer'] == 'YA'){
                            $pdf->Image($tickImage, 140.736+10, 203.694-5, 6);
                        }elseif ($questions[4]['answer'] == 'TIDAK'){
                            $pdf->Image($tickImage, 170.621+10, 203.694-5, 6);
                        }

                        if($questions[5]['answer'] == 'YA'){
                            $pdf->Image($tickImage, 140.736+10, 228.409-5, 6);
                        }elseif ($questions[5]['answer'] == 'TIDAK'){
                            $pdf->Image($tickImage, 170.621+10, 228.409-5, 6);
                        }

                        if($questions[6]['answer'] == 'YA'){
                            $pdf->Image($tickImage, 140.736+10, 240.692-5, 6);
                        }elseif ($questions[6]['answer'] == 'TIDAK'){
                            $pdf->Image($tickImage, 170.621+10, 240.692-5, 6);
                        }

                        if($questions[7]['answer'] == 'YA'){
                            $pdf->Image($tickImage, 140.736+10, 261.228-5, 6);
                        }elseif ($questions[7]['answer'] == 'TIDAK'){
                            $pdf->Image($tickImage, 170.621+10, 261.228-5, 6);
                        }

                    }
                }

            }
        }
        else{
            echo json_encode(
                array(
                    "status"=> "failed", 
                    "message"=> "Failed to get the data"
                )
            ); 
        }

        $select_stmt->close();
        $pdf->Output('D', "filled_".$deFormName."_".$_GET['file']."_form.pdf");
    }
    else if($file == 'ATS (H)' && $validator == 'METROLOGY'){
        $fillFile = 'forms/Metrology/ATS_FORM.pdf';

        $pdf = new PDFWithEllipse();
        $pageCount = $pdf->setSourceFile($fillFile);

        $select_stmt = $db->prepare("SELECT * FROM stamping A LEFT JOIN stamping_ext B ON A.id = B.stamp_id WHERE A.id = ?");
        // Check if the statement is prepared successfully
        if ($select_stmt) {
            // Bind variables to the prepared statement
            $select_stmt->bind_param('s', $id); // 'i' indicates the type of $id (integer)
            $select_stmt->execute();
            $result = $select_stmt->get_result();
            $message = '';

            if ($res = $result->fetch_assoc()) {
                $branch = null;
                $address1 = null;
                $address2 = null;
                $address3 = null;
                $address4 = null;
                $address5 = null;
                $pic = null;
                $pic_phone = null;

                if($res['branch'] != null && $res['branch'] != ''){
                    $branch = $res['branch'];
                    $branchQuery = "SELECT * FROM branches WHERE id = $branch";
                    $branchDetail = mysqli_query($db, $branchQuery);
                    $branchRow = mysqli_fetch_assoc($branchDetail);
                    
                    if(!empty($branchRow)){
                        $address1 = $branchRow['address'];
                        $address2 = $branchRow['address2'];
                        $address3 = $branchRow['address3'];
                        $address4 = $branchRow['address4'];
                        $address5 = $branchRow['address5'];
                        $pic = $branchRow['pic'];
                        $pic_phone = $branchRow['pic_contact'];
                    }
                }

                $capacityValue = null;
                $capacityDivision = null;
                $capacity = $res['capacity'];
                if($capacity != null && $capacity != ''){
                    $capacityQuery = "SELECT * FROM capacity WHERE id = $capacity";
                    $capacityDetail = mysqli_query($db, $capacityQuery);
                    $capacityRow = mysqli_fetch_assoc($capacityDetail);

                    if(!empty($capacityRow)){
                        $capacityValue = $capacityRow['capacity'] . searchUnitNameById($capacityRow['units'], $db);
                        $capacityDivision = $capacityRow['division'] . searchUnitNameById($capacityRow['division_unit'], $db);
                    }
                }

                if ($status == 'Complete'){
                    $actualPrintDate = date("d/m/Y", strtotime($res['stamping_date']));
                }

                for ($pageNo = 1; $pageNo <= $pageCount; $pageNo++) {
                    $templateId = $pdf->importPage($pageNo);
                    $size = $pdf->getTemplateSize($templateId);
                    $pdf->AddPage($size['orientation'], [$size['width'], $size['height']]);
                    $pdf->useTemplate($templateId);
                
                    // Fill in the fields for the current page
                    $pdf->SetFont('Arial', '', 10);
                    
                    // Example field placements for each page (you'll adjust these according to your PDF)
                    if ($pageNo == 1) {
                        // Fill in the fields at the appropriate positions
                        $pdf->SetXY(58, 56); 
                        $pdf->Write(0, $actualPrintDate); 

                        $pdf->Image($tickImage, 59.526, 73.865, 6);  // Adjust for Perdagangan

                        $pdf->SetXY(140.704, 67.5-1); // Adjust for Jenama
                        $pdf->Write(0, searchBrandNameById($res['brand'], $db)); 

                        $pdf->SetXY(150.704, 76.5); // Adjust for nama pembuat
                        $pdf->Write(0, searchCountryNameById($res['make_in'], $db)); 

                        $pdf->SetFont('Arial', 'B', 10);
                        $pdf->SetXY(18.648, 103.063-1); // Adjust for Customer Name
                        $pdf->Write(0, searchCustNameById($res['customers'], $db));
                        $pdf->SetFont('Arial', '', 10);

                        $pdf->SetXY(18.648, 107.133); // Adjust for {3. Alamat Pemilik Address 1}
                        $pdf->Write(0, $address1);

                        $pdf->SetXY(18.648, 111.188+1); // Adjust for {3. Alamat Pemilik Address 2}
                        $pdf->Write(0, $address2);
                        
                        $pdf->SetXY(18.648, 117.258); // Adjust for {3. Alamat Pemilik Address 3}
                        $pdf->Write(0, $address3);
                        
                        $pdf->SetXY(18.648, 121.258); // Adjust for {3. Alamat Pemilik Address 4}
                        $pdf->Write(0, $address4);
                        
                        $pdf->SetXY(18.648, 125.258); // Adjust for {3. Alamat Pemilik Address 5}
                        $pdf->Write(0, $address5);

                        $pdf->SetFillColor(255, 255, 255);  // cover up unneccesary text
                        $pdf->Rect(140.942, 90.294, 20, 10, 'F'); 
                        
                        $pdf->SetXY(140.942 , 100.294-2.4); // Adjust for {Jenis_alat}
                        $pdf->Write(0, searchJenisAlatNameByid($res['jenis_alat'], $db).' - ');
                        
                        $pdf->SetXY(140.942 , 104.294-2.4); // Adjust for {Jenis_alat}
                        $pdf->Write(0, searchMachineNameById($res['machine_type'], $db));

                        $pdf->SetXY(140.942 , 110.294-3); // Adjust for {Model}
                        $pdf->Write(0, searchModelNameById($res['model'], $db));

                        $pdf->SetXY(46.648, 127.570); // Adjust for {company name}
                        $pdf->Write(0, $compname);

                        $pdf->SetXY(16.648, 145.570-2); // Adjust for {No_Lesen}
                        $pdf->Write(0, $compcert);

                        $pdf->SetXY(16.648, 165.570-2); // Adjust for {No_Daftar_Syarikat}
                        $pdf->Write(0, $noDaftarSyarikat);

                        $pdf->SetXY(140.872, 117.258); // Adjust for {No_Siri}
                        $pdf->Write(0, $res['serial_no']);

                        $pdf->SetXY(148.872, 147.570); // Adjust for {Had_Terima}
                        $pdf->Write(0, $capacityValue);

                        $pdf->SetFillColor(255, 255, 255);  // cover up unneccesary text
                        $pdf->Rect(185.872, 147.570, 10, 10, 'F'); 

                        $pdf->SetXY(149.872, 157.258); // Adjust for {Senggatan}
                        $pdf->Write(0, $capacityDivision);

                        $pdf->SetFillColor(255, 255, 255);  // cover up unneccesary text
                        $pdf->Rect(190.872, 157.570, 10, 10, 'F'); 

                        # Adjust for {Keadaan Alat}
                        if ($res['stamping_type'] == 'NEW'){
                            $pdf->Image($tickImage, 126.141, 176.637, 6);
                        }elseif ($res['stamping_type'] == 'RENEWAL'){
                            $pdf->Image($tickImage, 173.141, 176.637, 6);
                        }

                        if (isset($companySignature) && $companySignature!=null && $companySignature!=""){
                            $pdf->Image($companySignature, 28, 198, 42);  // Adjust for company signature
                        }

                        if ($res['stamping_type'] == 'RENEWAL'){
                            $pdf->SetXY(140.141 , 205.637); // Adjust for {tarikh}
                            if (!empty($res['last_year_stamping_date'])){
                                $pdf->Write(0, date("d/m/Y", strtotime($res['last_year_stamping_date']))); 
                            } 

                            $pdf->SetXY(146.141 , 215.637); // Adjust for {Cawangan}
                            $pdf->Write(0, searchStateNameById($res['cawangan'], $db));

                            $pdf->SetXY(156.141 , 225.637); // Adjust for {no_penentusahan}
                            $pdf->Write(0, $res['no_daftar_lama']);
                        }
                    }
                }

            }
        }
        else{
            echo json_encode(
                array(
                    "status"=> "failed", 
                    "message"=> "Failed to get the data"
                )
            ); 
        }

        $select_stmt->close();
        $pdf->Output('D', "filled_metrology_".$_GET['file']."_form.pdf");
    }
    else if($file == 'ATS (H)' && $validator == 'DE METROLOGY'){
        $fillFile = $deFormPrefix.'ATS.pdf';

        $pdf = new PDFWithEllipse();
        $pageCount = $pdf->setSourceFile($fillFile);

        $select_stmt = $db->prepare("SELECT * FROM stamping A LEFT JOIN stamping_ext B ON A.id = B.stamp_id WHERE A.id = ?");
        // Check if the statement is prepared successfully
        if ($select_stmt) {
            // Bind variables to the prepared statement
            $select_stmt->bind_param('s', $id); // 'i' indicates the type of $id (integer)
            $select_stmt->execute();
            $result = $select_stmt->get_result();
            $message = '';

            if ($res = $result->fetch_assoc()) {
                $branch = null;
                $address1 = null;
                $address2 = null;
                $address3 = null;
                $address4 = null;
                $address5 = null;
                $pic = null;
                $pic_phone = null;

                if($res['branch'] != null && $res['branch'] != ''){
                    $branch = $res['branch'];
                    $branchQuery = "SELECT * FROM branches WHERE id = $branch";
                    $branchDetail = mysqli_query($db, $branchQuery);
                    $branchRow = mysqli_fetch_assoc($branchDetail);
                    
                    if(!empty($branchRow)){
                        $address1 = $branchRow['address'];
                        $address2 = $branchRow['address2'];
                        $address3 = $branchRow['address3'];
                        $address4 = $branchRow['address4'];
                        $address5 = $branchRow['address5'];
                        $pic = $branchRow['pic'];
                        $pic_phone = $branchRow['pic_contact'];
                    }
                }

                $capacityValue = null;
                $capacityDivision = null;
                $capacity = $res['capacity'];
                if($capacity != null && $capacity != ''){
                    $capacityQuery = "SELECT * FROM capacity WHERE id = $capacity";
                    $capacityDetail = mysqli_query($db, $capacityQuery);
                    $capacityRow = mysqli_fetch_assoc($capacityDetail);

                    if(!empty($capacityRow)){
                        $capacityValue = $capacityRow['capacity'] . searchUnitNameById($capacityRow['units'], $db);
                        $capacityDivision = $capacityRow['division'] . searchUnitNameById($capacityRow['division_unit'], $db);
                    }
                }

                if ($status == 'Complete'){
                    $actualPrintDate = date("d/m/Y", strtotime($res['stamping_date']));
                }

                for ($pageNo = 1; $pageNo <= $pageCount; $pageNo++) {
                    $templateId = $pdf->importPage($pageNo);
                    $size = $pdf->getTemplateSize($templateId);
                    $pdf->AddPage($size['orientation'], [$size['width'], $size['height']]);
                    $pdf->useTemplate($templateId);
                
                    // Fill in the fields for the current page
                    $pdf->SetFont('Arial', '', 10);
                    
                    // Example field placements for each page (you'll adjust these according to your PDF)
                    if ($pageNo == 1) {
                        // Fill in the fields at the appropriate positions
                        $pdf->SetXY(58, 53); 
                        $pdf->Write(0, $actualPrintDate); 

                        $pdf->Image($tickImage, 65.159, 69.865, 6); // Adjust for Kegunaan Alat

                        $pdf->SetFillColor(255, 255, 255);  // cover up unneccesary text
                        $pdf->Rect(130.635, 59.669-3, 70, 30, 'F');

                        $pdf->SetXY(130.635, 59.669-1); // Adjust for Jenama
                        $pdf->Write(0, searchBrandNameById($res['brand'], $db)); 

                        $pdf->SetFillColor(255, 255, 255);  // cover up unneccesary text
                        $pdf->Rect(145.803, 93.956-3, 50, 15, 'F');  
                        
                        $pdf->SetXY(142.803, 93.956-1); // Adjust for nama pembuat
                        $pdf->Write(0, searchCountryNameById($res['make_in'], $db)); 

                        $pdf->SetXY(22.648, 103.063-2); // Adjust for Customer Name
                        $pdf->SetFont('Arial', 'B', 10);
                        $pdf->Write(0, searchCustNameById($res['customers'], $db));
                        $pdf->SetFont('Arial', '', 10);

                        $pdf->SetXY(22.648, 107.133-2); // Adjust for {3. Alamat Pemilik Address 1}
                        $pdf->Write(0, $address1);

                        $pdf->SetXY(22.648, 111.188-2); // Adjust for {3. Alamat Pemilik Address 2}
                        $pdf->Write(0, $address2);
                        
                        $pdf->SetXY(22.648, 115.258-2); // Adjust for {3. Alamat Pemilik Address 3}
                        $pdf->Write(0, $address3);
                        
                        $pdf->SetXY(22.648, 119.258-2); // Adjust for {3. Alamat Pemilik Address 4}
                        $pdf->Write(0, $address4);
                        
                        $pdf->SetXY(22.648, 122.258-2); // Adjust for {3. Alamat Pemilik Address 5}
                        $pdf->Write(0, $address5);

                        $pdf->SetXY(21.648, 132.490-2); // Adjust for {Company_Name}
                        $pdf->Write(0, $compname);

                        $pdf->SetFillColor(255, 255, 255);  // cover up unneccesary text
                        $pdf->Rect(132.084, 111.188-3, 40, 10, 'F');

                        $pdf->SetXY(132.084, 111.188-1.5); // Adjust for {jenis_alat}
                        $pdf->Write(0, searchJenisAlatNameByid($res['jenis_alat'], $db).' - '. searchMachineNameById($res['machine_type'], $db));

                        $pdf->SetXY(130.942 , 120.294-2); // Adjust for {Model}
                        $pdf->Write(0, searchModelNameById($res['model'], $db));

                        $pdf->SetXY(22.648, 150.570-2); // Adjust for {No_Lesen}
                        $pdf->Write(0, $compcert);

                        $pdf->SetXY(126.872, 128.420-2); // Adjust for {No_Siri}
                        $pdf->Write(0, $res['serial_no']);

                        $pdf->SetFillColor(255, 255, 255);  // cover up unneccesary text
                        $pdf->Rect(145.803, 136.545-3, 55, 10, 'F');  

                        $pdf->SetXY(145.803, 136.545-1); // Adjust for {Had_Terima}
                        $pdf->Write(0, $capacityValue);

                        $pdf->SetFillColor(255, 255, 255);  // cover up unneccesary text
                        $pdf->Rect(145.803, 150.570-3, 55, 10, 'F');  

                        $pdf->SetXY(141.803, 149.570); // Adjust for {Senggatan}
                        $pdf->Write(0, $capacityDivision);

                        $pdf->SetXY(22.648 , 168.637-2); // Adjust for {no_daftar_syarikat}
                        $pdf->Write(0, $noDaftarSyarikat);

                        // Adjust for {Keadaan Alat}
                        if ($res['stamping_type'] == 'NEW'){
                            $pdf->Image($tickImage, 124.118+10, 163.637, 6); 
                        }elseif ($res['stamping_type'] == 'RENEWAL'){
                            $pdf->Image($tickImage, 155.141+10, 163.637, 6);
                        }

                        if (isset($companySignature) && $companySignature!=null && $companySignature!=""){
                            $pdf->Image($companySignature, 24, 184.223, 35);  // Adjust for company signature
                        }

                        if ($res['stamping_type'] == 'RENEWAL'){
                            $pdf->SetXY(126.243 , 184.902-2); // Adjust for {tarikh}
                            if (!empty($res['last_year_stamping_date'])){
                                $pdf->Write(0, date("d/m/Y", strtotime($res['last_year_stamping_date']))); 
                            } 

                            $pdf->SetXY(132.582 , 193.027-2); // Adjust for {Cawangan}
                            $pdf->Write(0, searchStateNameById($res['cawangan'], $db));

                            $pdf->SetXY(143.884 , 201.153-2); // Adjust for {no_penentusahan}
                            $pdf->Write(0, $res['no_daftar_lama']);
                        }
                        
                    }
                }

            }
        }
        else{
            echo json_encode(
                array(
                    "status"=> "failed", 
                    "message"=> "Failed to get the data"
                )
            ); 
        }

        $select_stmt->close();
        $pdf->Output('D', "filled_".$deFormName."_".$_GET['file']."_form.pdf");
    }
    else if($file == 'SIA' && $validator == 'METROLOGY'){
        $fillFile = 'forms/Metrology/SIA_FORM.pdf';

        $pdf = new PDFWithEllipse();
        $pageCount = $pdf->setSourceFile($fillFile);

        $select_stmt = $db->prepare("SELECT * FROM stamping A LEFT JOIN stamping_ext B ON A.id = B.stamp_id WHERE A.id = ?");
        // Check if the statement is prepared successfully
        if ($select_stmt) {
            // Bind variables to the prepared statement
            $select_stmt->bind_param('s', $id); // 'i' indicates the type of $id (integer)
            $select_stmt->execute();
            $result = $select_stmt->get_result();
            $message = '';

            if ($res = $result->fetch_assoc()) {
                $branch = null;
                $address1 = null;
                $address2 = null;
                $address3 = null;
                $address4 = null;
                $address5 = null;
                $pic = null;
                $pic_phone = null;

                if($res['branch'] != null && $res['branch'] != ''){
                    $branch = $res['branch'];
                    $branchQuery = "SELECT * FROM branches WHERE id = $branch";
                    $branchDetail = mysqli_query($db, $branchQuery);
                    $branchRow = mysqli_fetch_assoc($branchDetail);
                    
                    if(!empty($branchRow)){
                        $address1 = $branchRow['address'];
                        $address2 = $branchRow['address2'];
                        $address3 = $branchRow['address3'];
                        $address4 = $branchRow['address4'];
                        $address5 = $branchRow['address5'];
                        $pic = $branchRow['pic'];
                        $pic_phone = $branchRow['pic_contact'];
                    }
                }

                $capacityValue = null;
                $capacityDivision = null;
                $capacity = $res['capacity'];
                if($capacity != null && $capacity != ''){
                    $capacityQuery = "SELECT * FROM capacity WHERE id = $capacity";
                    $capacityDetail = mysqli_query($db, $capacityQuery);
                    $capacityRow = mysqli_fetch_assoc($capacityDetail);

                    if(!empty($capacityRow)){
                        $capacityValue = $capacityRow['capacity'] . searchUnitNameById($capacityRow['units'], $db);
                        $capacityDivision = $capacityRow['division'] . searchUnitNameById($capacityRow['division_unit'], $db);
                    }
                }

                if ($status == 'Complete'){
                    $actualPrintDate = date("d/m/Y", strtotime($res['stamping_date']));
                }

                for ($pageNo = 1; $pageNo <= $pageCount; $pageNo++) {
                    $templateId = $pdf->importPage($pageNo);
                    $size = $pdf->getTemplateSize($templateId);
                    $pdf->AddPage($size['orientation'], [$size['width'], $size['height']]);
                    $pdf->useTemplate($templateId);
                
                    // Fill in the fields for the current page
                    $pdf->SetFont('Arial', '', 8);
                    
                    // Example field placements for each page (you'll adjust these according to your PDF)
                    if ($pageNo == 1) {
                        // Fill in the fields at the appropriate positions
                        $pdf->SetFont('Arial', 'B', 8);
                        $pdf->SetXY(25.648, 48); // Adjust for Customer Name
                        $pdf->Write(0, searchCustNameById($res['customers'], $db));
                        $pdf->SetFont('Arial', '', 8);
                        $pdf->Write(0, ', '.$address1);

                        $pdf->SetXY(25.648, 52.5); // Adjust for {3. Alamat Pemilik Address 2}
                        $pdf->Write(0, $address2 . ' ' . $address3);

                        $pdf->SetXY(25.648, 57.5); // Adjust for {3. Alamat Pemilik Address 2}
                        $pdf->Write(0, $address4 . ' ' . $address5);

                        $pdf->SetFont('Arial', '', 10);

                        $pdf->SetXY(78, 61); // Adjust for {No_Daftar_Syarikat}
                        $pdf->Write(0, $noDaftarSyarikat);

                        $pdf->SetXY(63, 69); // Adjust for {No_Lesen}
                        $pdf->Write(0, $compcert);

                        $pdf->SetXY(68, 78); 
                        $pdf->Write(0, $currentDate); 

                        $pdf->Image($tickImage, 77, 91.5, 6);  // Adjust for Perdagangan

                        $pdf->SetXY(157.704, 102.5); // Adjust for nama pembuat
                        $pdf->Write(0, searchCountryNameById($res['make_in'], $db)); 

                        $pdf->SetFont('Arial', '', 8);
                        # Adjust for {Nilai Jangka Maksima}
                        if ($res['nilai_jangka'] == '30'){
                            $pdf->Image($tickImage, 135, 53, 6);  // Adjust for Perdagangan
                        }else{
                            $pdf->Image($tickImage, 135, 57, 6);
                            $pdf->SetXY(144, 61);
                            $pdf->Write(0, $res['nilai_jangka_other']); 
                        }

                        # Adjust for {Diperbuat Daripada}
                        if ($res['diperbuat_daripada'] == 'KACA'){
                            $pdf->Image($tickImage, 135, 70, 6);
                        }else{
                            $pdf->Image($tickImage, 135, 75, 6);
                            $pdf->SetXY(144, 78);
                            $pdf->Write(0, $res['diperbuat_daripada_other']); 
                        }

                        # Adjust for {Jenama}
                        if ($res['diperbuat_daripada'] == 'BONZER'){
                            $pdf->Image($tickImage, 135, 69, 6);
                        }else{
                            $pdf->Image($tickImage, 135, 91.5, 6);
                            $pdf->SetXY(143, 95); 
                            $pdf->Write(0, searchBrandNameById($res['brand'], $db)); 
                        }

                        $pdf->SetFont('Arial', '', 10);

                        # Adjust for {Keadaan Alat}
                        if ($res['stamping_type'] == 'NEW'){
                            $pdf->Image($tickImage, 146.141, 115.637, 6);
                        }elseif ($res['stamping_type'] == 'RENEWAL'){
                            $pdf->Image($tickImage, 177.141, 115.637, 6);
                        }

                        if (isset($companySignature) && $companySignature!=null && $companySignature!=""){
                            $pdf->Image($companySignature, 100, 238, 44);  // Adjust for company signature
                        }

                        if ($res['stamping_type'] == 'RENEWAL'){
                            $pdf->SetXY(53, 118.637); // Adjust for {tarikh}
                            if (!empty($res['last_year_stamping_date'])){
                                $pdf->Write(0, date("d/m/Y", strtotime($res['last_year_stamping_date']))); 
                            } 

                            $pdf->SetXY(58, 127); // Adjust for {Cawangan}
                            $pdf->Write(0, searchStateNameById($res['cawangan'], $db));
    
                            $pdf->SetXY(71, 134.637); // Adjust for {no_penentusahan}
                            $pdf->Write(0, $res['no_daftar_lama']);
                        }
                    }
                }

            }
        }
        else{
            echo json_encode(
                array(
                    "status"=> "failed", 
                    "message"=> "Failed to get the data"
                )
            ); 
        }

        $select_stmt->close();
        $pdf->Output('D', "filled_metrology_".$_GET['file']."_form.pdf");
    }
    else if($file == 'SIA' && $validator == 'DE METROLOGY'){
        $fillFile = $deFormPrefix.'SIA.pdf';

        $pdf = new PDFWithEllipse();
        $pageCount = $pdf->setSourceFile($fillFile);

        $select_stmt = $db->prepare("SELECT * FROM stamping A LEFT JOIN stamping_ext B ON A.id = B.stamp_id WHERE A.id = ?");
        // Check if the statement is prepared successfully
        if ($select_stmt) {
            // Bind variables to the prepared statement
            $select_stmt->bind_param('s', $id); // 'i' indicates the type of $id (integer)
            $select_stmt->execute();
            $result = $select_stmt->get_result();
            $message = '';

            if ($res = $result->fetch_assoc()) {
                $branch = null;
                $address1 = null;
                $address2 = null;
                $address3 = null;
                $address4 = null;
                $address5 = null;
                $pic = null;
                $pic_phone = null;

                if($res['branch'] != null && $res['branch'] != ''){
                    $branch = $res['branch'];
                    $branchQuery = "SELECT * FROM branches WHERE id = $branch";
                    $branchDetail = mysqli_query($db, $branchQuery);
                    $branchRow = mysqli_fetch_assoc($branchDetail);
                    
                    if(!empty($branchRow)){
                        $address1 = $branchRow['address'];
                        $address2 = $branchRow['address2'];
                        $address3 = $branchRow['address3'];
                        $address4 = $branchRow['address4'];
                        $address5 = $branchRow['address5'];
                        $pic = $branchRow['pic'];
                        $pic_phone = $branchRow['pic_contact'];
                    }
                }

                $capacityValue = null;
                $capacityDivision = null;
                $capacity = $res['capacity'];
                if($capacity != null && $capacity != ''){
                    $capacityQuery = "SELECT * FROM capacity WHERE id = $capacity";
                    $capacityDetail = mysqli_query($db, $capacityQuery);
                    $capacityRow = mysqli_fetch_assoc($capacityDetail);

                    if(!empty($capacityRow)){
                        $capacityValue = $capacityRow['capacity'] . searchUnitNameById($capacityRow['units'], $db);
                        $capacityDivision = $capacityRow['division'] . searchUnitNameById($capacityRow['division_unit'], $db);
                    }
                }

                if ($status == 'Complete'){
                    $actualPrintDate = date("d/m/Y", strtotime($res['stamping_date']));
                }

                for ($pageNo = 1; $pageNo <= $pageCount; $pageNo++) {
                    $templateId = $pdf->importPage($pageNo);
                    $size = $pdf->getTemplateSize($templateId);
                    $pdf->AddPage($size['orientation'], [$size['width'], $size['height']]);
                    $pdf->useTemplate($templateId);
                
                    // Fill in the fields for the current page
                    $pdf->SetFont('Arial', '', 10);
                    
                    // Example field placements for each page (you'll adjust these according to your PDF)
                    if ($pageNo == 1) {
                        // Fill in the fields at the appropriate positions
                        $pdf->SetFont('Arial', 'B', 8);
                        $pdf->SetXY(25.648, 48); // Adjust for Customer Name
                        $pdf->Write(0, searchCustNameById($res['customers'], $db));
                        $pdf->SetFont('Arial', '', 8);
                        $pdf->Write(0, ', '.$address1);

                        $pdf->SetXY(25.648, 52.5); // Adjust for {3. Alamat Pemilik Address 2}
                        $pdf->Write(0, $address2 . ' ' . $address3);

                        $pdf->SetXY(25.648, 57.5); // Adjust for {3. Alamat Pemilik Address 2}
                        $pdf->Write(0, $address4 . ' ' . $address5);

                        $pdf->SetFont('Arial', '', 10);

                        $pdf->SetXY(78, 61); // Adjust for {No_Daftar_Syarikat}
                        $pdf->Write(0, $noDaftarSyarikat);

                        $pdf->SetXY(63, 69); // Adjust for {No_Lesen}
                        $pdf->Write(0, $compcert);

                        $pdf->SetXY(68, 78); 
                        $pdf->Write(0, $currentDate); 

                        $pdf->Image($tickImage, 77, 91.5, 6);  // Adjust for Perdagangan

                        $pdf->SetXY(157.704, 102.5); // Adjust for nama pembuat
                        $pdf->Write(0, searchCountryNameById($res['make_in'], $db)); 

                        $pdf->SetFont('Arial', '', 8);
                        # Adjust for {Nilai Jangka Maksima}
                        if ($res['nilai_jangka'] == '30'){
                            $pdf->Image($tickImage, 135, 53, 6);  // Adjust for Perdagangan
                        }else{
                            $pdf->Image($tickImage, 135, 57, 6);
                            $pdf->SetXY(144, 61);
                            $pdf->Write(0, $res['nilai_jangka_other']); 
                        }

                        # Adjust for {Diperbuat Daripada}
                        if ($res['diperbuat_daripada'] == 'KACA'){
                            $pdf->Image($tickImage, 135, 70, 6);
                        }else{
                            $pdf->Image($tickImage, 135, 75, 6);
                            $pdf->SetXY(144, 78);
                            $pdf->Write(0, $res['diperbuat_daripada_other']); 
                        }

                        # Adjust for {Jenama}
                        if ($res['diperbuat_daripada'] == 'BONZER'){
                            $pdf->Image($tickImage, 135, 69, 6);
                        }else{
                            $pdf->Image($tickImage, 135, 91.5, 6);
                            $pdf->SetXY(143, 95); 
                            $pdf->Write(0, searchBrandNameById($res['brand'], $db)); 
                        }

                        $pdf->SetFont('Arial', '', 10);

                        # Adjust for {Keadaan Alat}
                        if ($res['stamping_type'] == 'NEW'){
                            $pdf->Image($tickImage, 146.141, 115.637, 6);
                        }elseif ($res['stamping_type'] == 'RENEWAL'){
                            $pdf->Image($tickImage, 177.141, 115.637, 6);
                        }

                        if (isset($companySignature) && $companySignature!=null && $companySignature!=""){
                            $pdf->Image($companySignature, 100, 238, 44);  // Adjust for company signature
                        }

                        if ($res['stamping_type'] == 'RENEWAL'){
                            $pdf->SetXY(53, 118.637); // Adjust for {tarikh}
                            if (!empty($res['last_year_stamping_date'])){
                                $pdf->Write(0, date("d/m/Y", strtotime($res['last_year_stamping_date']))); 
                            } 

                            $pdf->SetXY(58, 127); // Adjust for {Cawangan}
                            $pdf->Write(0, searchStateNameById($res['cawangan'], $db));
    
                            $pdf->SetXY(71, 134.637); // Adjust for {no_penentusahan}
                            $pdf->Write(0, $res['no_daftar_lama']);
                        }
                    }
                }

            }
        }
        else{
            echo json_encode(
                array(
                    "status"=> "failed", 
                    "message"=> "Failed to get the data"
                )
            ); 
        }

        $select_stmt->close();
        $pdf->Output('D', "filled_".$deFormName."_".$_GET['file']."_form.pdf");
    }
    else if($file == 'BAP' && $validator == 'METROLOGY'){
        $fillFile = 'forms/Metrology/BAP_FORM.pdf';

        $pdf = new PDFWithEllipse();
        $pageCount = $pdf->setSourceFile($fillFile);

        $select_stmt = $db->prepare("SELECT * FROM stamping A LEFT JOIN stamping_ext B ON A.id = B.stamp_id WHERE A.id = ?");
        // Check if the statement is prepared successfully
        if ($select_stmt) {
            // Bind variables to the prepared statement
            $select_stmt->bind_param('s', $id); // 'i' indicates the type of $id (integer)
            $select_stmt->execute();
            $result = $select_stmt->get_result();
            $message = '';

            if ($res = $result->fetch_assoc()) {
                $branch = null;
                $address1 = null;
                $address2 = null;
                $address3 = null;
                $address4 = null;
                $address5 = null;
                $pic = null;
                $pic_phone = null;

                if($res['branch'] != null && $res['branch'] != ''){
                    $branch = $res['branch'];
                    $branchQuery = "SELECT * FROM branches WHERE id = $branch";
                    $branchDetail = mysqli_query($db, $branchQuery);
                    $branchRow = mysqli_fetch_assoc($branchDetail);
                    
                    if(!empty($branchRow)){
                        $address1 = $branchRow['address'];
                        $address2 = $branchRow['address2'];
                        $address3 = $branchRow['address3'];
                        $address4 = $branchRow['address4'];
                        $address5 = $branchRow['address5'];
                        $pic = $branchRow['pic'];
                        $pic_phone = $branchRow['pic_contact'];
                    }
                }

                $capacityValue = null;
                $capacityDivision = null;
                $capacity = $res['capacity'];
                if($capacity != null && $capacity != ''){
                    $capacityQuery = "SELECT * FROM capacity WHERE id = $capacity";
                    $capacityDetail = mysqli_query($db, $capacityQuery);
                    $capacityRow = mysqli_fetch_assoc($capacityDetail);

                    if(!empty($capacityRow)){
                        $capacityValue = $capacityRow['capacity'] . searchUnitNameById($capacityRow['units'], $db);
                        $capacityDivision = $capacityRow['division'] . searchUnitNameById($capacityRow['division_unit'], $db);
                    }
                }

                if ($status == 'Complete'){
                    $actualPrintDate = date("d/m/Y", strtotime($res['stamping_date']));
                }

                for ($pageNo = 1; $pageNo <= $pageCount; $pageNo++) {
                    $templateId = $pdf->importPage($pageNo);
                    $size = $pdf->getTemplateSize($templateId);
                    $pdf->AddPage($size['orientation'], [$size['width'], $size['height']]);
                    $pdf->useTemplate($templateId);
                
                    // Fill in the fields for the current page
                    $pdf->SetFont('Arial', '', 8);
                    
                    // Example field placements for each page (you'll adjust these according to your PDF)
                    if ($pageNo == 1) {
                        // Fill in the fields at the appropriate positions
                        $pdf->SetFont('Arial', 'B', 10);
                        $pdf->SetXY(88.283, 53.668-2); // Adjust for Customer Name
                        $pdf->Write(0, searchCustNameById($res['customers'], $db));
                        $pdf->SetFont('Arial', '', 10);

                        $pdf->SetXY(21.608, 60.812-2); // Adjust for {3. Alamat Pemilik Address 2}
                        $pdf->Write(0, $address1 . ' ' .$address2);

                        $pdf->SetXY(21.608, 67.938-2); // Adjust for {3. Alamat Pemilik Address 2}
                        $pdf->Write(0, $address3 . ' ' .$address4);

                        $pdf->SetXY(21.608, 72.938-2); // Adjust for {3. Alamat Pemilik Address 2}
                        $pdf->Write(0, $address5);

                        $pdf->SetXY(34.149, 84.448-2); // Adjust for {Pembaik_name}
                        $pdf->Write(0, $compname);

                        $pdf->SetXY(41.469, 94.256-2); // Adjust for {No_Lesen}
                        $pdf->Write(0, $compcert);

                        $pdf->SetXY(120.122, 84.448-2); // Adjust for {Nama_Wakil_Pembaik}
                        $pdf->Write(0, searchStaffNameById($res['assignTo'], $db));

                        $pdf->SetXY(123.120, 94.256-2); // Adjust for {No_KP}
                        $pdf->Write(0, searchStaffICById($res['assignTo'], $db));

                        $pdf->SetXY(54.840, 104.045-2); // {Borang_e}
                        $pdf->Write(0, $res['borang_e']); 

                        $pdf->SetXY(72.620, 120.591-2); // {pam_no}
                        $pdf->Write(0, $res['pam_no']); 

                        $pdf->SetXY(71.226, 130.416-2); // {kelulusan_bentuk}
                        $pdf->Write(0, $res['kelulusan_bentuk']); 

                        $pdf->SetXY(70.679, 140.241-2); // {model}
                        $pdf->Write(0, searchModelNameById($res['model'], $db));

                        $pdf->SetXY(71.226, 150.066-2); // {no_siri}
                        $pdf->Write(0, $res['serial_no']); 

                        # Adjust for {jenama}
                        if ($res['jenama'] == 'GRACO'){
                            $pdf->Image($tickImage, 168, 125.5, 6);
                        }elseif ($res['jenama'] == 'BADGER'){
                            $pdf->Image($tickImage, 168, 135.637, 6);
                        }elseif ($res['jenama'] == 'OTHER'){
                            $pdf->SetXY(125.837, 155.692-2);
                            $pdf->Write(0, $res['jenama_other']); 
                        }

                        if($res['alat_type'] == 'AUTOMATIK'){
                            $pdf->Ellipse(55, 169, 10, 4, 'D', [200, 255, 200]);
                        }elseif($res['alat_type'] == 'MANUAL'){
                            $pdf->Ellipse(73, 169, 8, 4, 'D', [200, 255, 200]);
                        }elseif($res['alat_type'] == 'PNEUMATIK'){
                            $pdf->Ellipse(92, 169, 11, 4, 'D', [200, 255, 200]);
                        }

                        $pdf->SetXY(144.252, 170.421-2); // {kadar_pengaliran}
                        $pdf->Write(0, $res['kadar_pengaliran']); 

                        if ($res['bentuk_penunjuk'] == 'MEKANIKAL'){
                            $pdf->Image($tickImage, 75, 185, 6);  // {bentuk_penunjuk}
                        }else if ($res['bentuk_penunjuk'] == 'DIGITAL'){
                            $pdf->Image($tickImage, 75, 195, 6); // {bentuk_penunjuk}
                        }

                        if (isset($companySignature) && $companySignature!=null && $companySignature!=""){
                            $pdf->Image($companySignature, 118.664, 217.083, 41);  // Adjust for company signature
                        }

                        if ($res['stamping_type'] == 'RENEWAL'){
                            $pdf->SetXY(42.404, 216.388-2); // Adjust for {tarikh}
                            if (!empty($res['last_year_stamping_date'])){
                                $pdf->Write(0, date("d/m/Y", strtotime($res['last_year_stamping_date']))); 
                            } 

                            $pdf->SetXY(50.059, 226.213-2); // Adjust for {Cawangan}
                            $pdf->Write(0, searchStateNameById($res['cawangan'], $db));
    
                            $pdf->SetXY(65.846, 236.162-2); // Adjust for {no_penentusahan}
                            $pdf->Write(0, $res['no_daftar_lama']);
                        }
                    }
                }

            }
        }
        else{
            echo json_encode(
                array(
                    "status"=> "failed", 
                    "message"=> "Failed to get the data"
                )
            ); 
        }

        $select_stmt->close();
        $pdf->Output('D', "filled_metrology_".$_GET['file']."_form.pdf");
    }
    else if($file == 'BAP' && $validator == 'DE METROLOGY'){
        $fillFile = $deFormPrefix.'BAP.pdf';

        $pdf = new PDFWithEllipse();
        $pageCount = $pdf->setSourceFile($fillFile);

        $select_stmt = $db->prepare("SELECT * FROM stamping A LEFT JOIN stamping_ext B ON A.id = B.stamp_id WHERE A.id = ?");
        // Check if the statement is prepared successfully
        if ($select_stmt) {
            // Bind variables to the prepared statement
            $select_stmt->bind_param('s', $id); // 'i' indicates the type of $id (integer)
            $select_stmt->execute();
            $result = $select_stmt->get_result();
            $message = '';

            if ($res = $result->fetch_assoc()) {
                $branch = null;
                $address1 = null;
                $address2 = null;
                $address3 = null;
                $address4 = null;
                $address5 = null;
                $pic = null;
                $pic_phone = null;

                if($res['branch'] != null && $res['branch'] != ''){
                    $branch = $res['branch'];
                    $branchQuery = "SELECT * FROM branches WHERE id = $branch";
                    $branchDetail = mysqli_query($db, $branchQuery);
                    $branchRow = mysqli_fetch_assoc($branchDetail);
                    
                    if(!empty($branchRow)){
                        $address1 = $branchRow['address'];
                        $address2 = $branchRow['address2'];
                        $address3 = $branchRow['address3'];
                        $address4 = $branchRow['address4'];
                        $address5 = $branchRow['address5'];
                        $pic = $branchRow['pic'];
                        $pic_phone = $branchRow['pic_contact'];
                    }
                }

                $capacityValue = null;
                $capacityDivision = null;
                $capacity = $res['capacity'];
                if($capacity != null && $capacity != ''){
                    $capacityQuery = "SELECT * FROM capacity WHERE id = $capacity";
                    $capacityDetail = mysqli_query($db, $capacityQuery);
                    $capacityRow = mysqli_fetch_assoc($capacityDetail);

                    if(!empty($capacityRow)){
                        $capacityValue = $capacityRow['capacity'] . searchUnitNameById($capacityRow['units'], $db);
                        $capacityDivision = $capacityRow['division'] . searchUnitNameById($capacityRow['division_unit'], $db);
                    }
                }

                if ($status == 'Complete'){
                    $actualPrintDate = date("d/m/Y", strtotime($res['stamping_date']));
                }

                for ($pageNo = 1; $pageNo <= $pageCount; $pageNo++) {
                    $templateId = $pdf->importPage($pageNo);
                    $size = $pdf->getTemplateSize($templateId);
                    $pdf->AddPage($size['orientation'], [$size['width'], $size['height']]);
                    $pdf->useTemplate($templateId);
                
                    // Fill in the fields for the current page
                    $pdf->SetFont('Arial', '', 10);
                    
                    // Example field placements for each page (you'll adjust these according to your PDF)
                    if ($pageNo == 1) {
                        // Fill in the fields at the appropriate positions
                        $pdf->SetFont('Arial', 'B', 10);
                        $pdf->SetXY(88.283, 53.668-2); // Adjust for Customer Name
                        $pdf->Write(0, searchCustNameById($res['customers'], $db));
                        $pdf->SetFont('Arial', '', 10);

                        $pdf->SetXY(21.608, 60.812-2); // Adjust for {3. Alamat Pemilik Address 2}
                        $pdf->Write(0, $address1 . ' ' .$address2);

                        $pdf->SetXY(21.608, 67.938-2); // Adjust for {3. Alamat Pemilik Address 2}
                        $pdf->Write(0, $address3 . ' ' .$address4);

                        $pdf->SetXY(21.608, 72.938-2); // Adjust for {3. Alamat Pemilik Address 2}
                        $pdf->Write(0, $address5);

                        $pdf->SetXY(34.149, 84.448-2); // Adjust for {Pembaik_name}
                        $pdf->Write(0, $compname);

                        $pdf->SetXY(41.469, 94.256-2); // Adjust for {No_Lesen}
                        $pdf->Write(0, $compcert);

                        $pdf->SetXY(120.122, 84.448-2); // Adjust for {Nama_Wakil_Pembaik}
                        $pdf->Write(0, searchStaffNameById($res['assignTo'], $db));

                        $pdf->SetXY(123.120, 94.256-2); // Adjust for {No_KP}
                        $pdf->Write(0, searchStaffICById($res['assignTo'], $db));

                        $pdf->SetXY(54.840, 104.045-2); // {Borang_e}
                        $pdf->Write(0, $res['borang_e']); 

                        $pdf->SetXY(72.620, 120.591-2); // {pam_no}
                        $pdf->Write(0, $res['pam_no']); 

                        $pdf->SetXY(71.226, 130.416-2); // {kelulusan_bentuk}
                        $pdf->Write(0, $res['kelulusan_bentuk']); 

                        $pdf->SetXY(70.679, 140.241-2); // {model}
                        $pdf->Write(0, searchModelNameById($res['model'], $db));

                        $pdf->SetXY(71.226, 150.066-2); // {no_siri}
                        $pdf->Write(0, $res['serial_no']); 

                        # Adjust for {jenama}
                        if ($res['jenama'] == 'GRACO'){
                            $pdf->Image($tickImage, 168, 125.5, 6);
                        }elseif ($res['jenama'] == 'BADGER'){
                            $pdf->Image($tickImage, 168, 135.637, 6);
                        }elseif ($res['jenama'] == 'OTHER'){
                            $pdf->SetXY(125.837, 155.692-2);
                            $pdf->Write(0, $res['jenama_other']); 
                        }

                        if($res['alat_type'] == 'AUTOMATIK'){
                            $pdf->Ellipse(55, 169, 10, 4, 'D', [200, 255, 200]);
                        }elseif($res['alat_type'] == 'MANUAL'){
                            $pdf->Ellipse(73, 169, 8, 4, 'D', [200, 255, 200]);
                        }elseif($res['alat_type'] == 'PNEUMATIK'){
                            $pdf->Ellipse(92, 169, 11, 4, 'D', [200, 255, 200]);
                        }

                        $pdf->SetXY(144.252, 170.421-2); // {kadar_pengaliran}
                        $pdf->Write(0, $res['kadar_pengaliran']); 

                        if ($res['bentuk_penunjuk'] == 'MEKANIKAL'){
                            $pdf->Image($tickImage, 75, 185, 6);  // {bentuk_penunjuk}
                        }else if ($res['bentuk_penunjuk'] == 'DIGITAL'){
                            $pdf->Image($tickImage, 75, 195, 6); // {bentuk_penunjuk}
                        }

                        if (isset($companySignature) && $companySignature!=null && $companySignature!=""){
                            $pdf->Image($companySignature, 118.664, 217.083, 41);  // Adjust for company signature
                        }

                        if ($res['stamping_type'] == 'RENEWAL'){
                            $pdf->SetXY(42.404, 216.388-2); // Adjust for {tarikh}
                            if (!empty($res['last_year_stamping_date'])){
                                $pdf->Write(0, date("d/m/Y", strtotime($res['last_year_stamping_date']))); 
                            } 

                            $pdf->SetXY(50.059, 226.213-2); // Adjust for {Cawangan}
                            $pdf->Write(0, searchStateNameById($res['cawangan'], $db));
    
                            $pdf->SetXY(65.846, 236.162-2); // Adjust for {no_penentusahan}
                            $pdf->Write(0, $res['no_daftar_lama']);
                        }
                    }
                }

            }
        }
        else{
            echo json_encode(
                array(
                    "status"=> "failed", 
                    "message"=> "Failed to get the data"
                )
            ); 
        }

        $select_stmt->close();
        $pdf->Output('D', "filled_".$deFormName."_".$_GET['file']."_form.pdf");
    }
    else if($file == 'SIC' && $validator == 'METROLOGY'){
        $fillFile = 'forms/Metrology/SIC_FORM.pdf';

        $pdf = new PDFWithEllipse();
        $pageCount = $pdf->setSourceFile($fillFile);

        $select_stmt = $db->prepare("SELECT * FROM stamping A LEFT JOIN stamping_ext B ON A.id = B.stamp_id WHERE A.id = ?");
        // Check if the statement is prepared successfully
        if ($select_stmt) {
            // Bind variables to the prepared statement
            $select_stmt->bind_param('s', $id); // 'i' indicates the type of $id (integer)
            $select_stmt->execute();
            $result = $select_stmt->get_result();
            $message = '';

            if ($res = $result->fetch_assoc()) {
                $branch = null;
                $address1 = null;
                $address2 = null;
                $address3 = null;
                $address4 = null;
                $address5 = null;
                $pic = null;
                $pic_phone = null;

                if($res['branch'] != null && $res['branch'] != ''){
                    $branch = $res['branch'];
                    $branchQuery = "SELECT * FROM branches WHERE id = $branch";
                    $branchDetail = mysqli_query($db, $branchQuery);
                    $branchRow = mysqli_fetch_assoc($branchDetail);
                    
                    if(!empty($branchRow)){
                        $address1 = $branchRow['address'];
                        $address2 = $branchRow['address2'];
                        $address3 = $branchRow['address3'];
                        $address4 = $branchRow['address4'];
                        $address5 = $branchRow['address5'];
                        $pic = $branchRow['pic'];
                        $pic_phone = $branchRow['pic_contact'];
                    }
                }

                $capacityValue = null;
                $capacityDivision = null;
                $capacity = $res['capacity'];
                if($capacity != null && $capacity != ''){
                    $capacityQuery = "SELECT * FROM capacity WHERE id = $capacity";
                    $capacityDetail = mysqli_query($db, $capacityQuery);
                    $capacityRow = mysqli_fetch_assoc($capacityDetail);

                    if(!empty($capacityRow)){
                        $capacityValue = $capacityRow['capacity'] . searchUnitNameById($capacityRow['units'], $db);
                        $capacityDivision = $capacityRow['division'] . searchUnitNameById($capacityRow['division_unit'], $db);
                    }
                }

                if ($status == 'Complete'){
                    $actualPrintDate = date("d/m/Y", strtotime($res['stamping_date']));
                }

                for ($pageNo = 1; $pageNo <= $pageCount; $pageNo++) {
                    $templateId = $pdf->importPage($pageNo);
                    $size = $pdf->getTemplateSize($templateId);
                    $pdf->AddPage($size['orientation'], [$size['width'], $size['height']]);
                    $pdf->useTemplate($templateId);
                
                    // Fill in the fields for the current page
                    $pdf->SetFont('Arial', '', 8);
                    
                    // Example field placements for each page (you'll adjust these according to your PDF)
                    if ($pageNo == 1) {
                        // Fill in the fields at the appropriate positions
                        $pdf->SetFont('Arial', 'B', 10);
                        $pdf->SetXY(80.283, 51.668-2); // Adjust for Customer Name
                        $pdf->Write(0, searchCustNameById($res['customers'], $db));
                        $pdf->SetFont('Arial', '', 10);

                        $pdf->SetXY(15.608, 58.812-2); // Adjust for {3. Alamat Pemilik Address 2}
                        $pdf->Write(0, $address1 . ' ' .$address2);

                        $pdf->SetXY(15.608, 65.938-2); // Adjust for {3. Alamat Pemilik Address 2}
                        $pdf->Write(0, $address3 . ' ' .$address4);

                        $pdf->SetXY(15.608, 70.938-2); // Adjust for {3. Alamat Pemilik Address 2}
                        $pdf->Write(0, $address5);

                        $pdf->SetXY(28.149, 89); // Adjust for {Pembaik_name}
                        $pdf->Write(0, $compname);

                        $pdf->SetXY(35.469, 98.5); // Adjust for {No_Lesen}
                        $pdf->Write(0, $compcert);

                        $pdf->SetXY(125.122, 90.448-2); // Adjust for {Nama_Wakil_Pembaik}
                        $pdf->Write(0, searchStaffNameById($res['assignTo'], $db));

                        $pdf->SetXY(128.120, 98.5); // Adjust for {No_KP}
                        $pdf->Write(0, searchStaffICById($res['assignTo'], $db));

                        $pdf->SetXY(45.840, 110.045-1.5); // {Borang_e}
                        $pdf->Write(0, $res['borang_e']); 

                        $pdf->Image($tickImage, 174, 115.5, 6); // {Kegunaan_alat}

                        $pdf->SetXY(43.679, 130.241-2); // {model}
                        $pdf->Write(0, searchModelNameById($res['model'], $db));

                        $pdf->SetXY(85.840, 140.045-2); // {nilai_jangkaan_maksimum}
                        $pdf->Write(0, $res['nilai_jangkaan_maksimum']); 

                        # Adjust for {bahan_pembuat}
                        if ($res['bahan_pembuat'] == 'PANCALOGAM'){
                            $pdf->Image($tickImage, 65, 154.637, 6);
                        }elseif ($res['bahan_pembuat'] == 'LOGAM BERENAMEL'){
                            $pdf->Image($tickImage, 65, 164.637, 6);
                        }elseif ($res['bahan_pembuat'] == 'BESI BERSADUR'){
                            $pdf->Image($tickImage, 65, 174.637, 6);
                        }elseif ($res['bahan_pembuat'] == 'KACA'){
                            $pdf->Image($tickImage, 174, 154.637, 6);
                        }elseif ($res['bahan_pembuat'] == 'TEMBIKAR'){
                            $pdf->Image($tickImage, 174, 164.637, 6);
                        }elseif ($res['bahan_pembuat'] == 'KELULI'){
                            $pdf->Image($tickImage, 174, 174.637, 6);
                        }elseif ($res['bahan_pembuat'] == 'OTHER'){
                            $pdf->Image($tickImage, 65, 184, 6);
                            $pdf->SetXY(22.837, 192);
                            $pdf->Write(0, $res['bahan_pembuat_other']); 
                        }

                        if (isset($companySignature) && $companySignature!=null && $companySignature!=""){
                            $pdf->Image($companySignature, 125.664, 213.083, 41);  // Adjust for company signature
                        }

                        if ($res['stamping_type'] == 'RENEWAL'){
                            $pdf->SetXY(39.404, 211.388); // Adjust for {tarikh}
                            if (!empty($res['last_year_stamping_date'])){
                                $pdf->Write(0, date("d/m/Y", strtotime($res['last_year_stamping_date']))); 
                            } 

                            $pdf->SetXY(42.059, 224.213-2.5); // Adjust for {Cawangan}
                            $pdf->Write(0, searchStateNameById($res['cawangan'], $db));
    
                            $pdf->SetXY(56.846, 234.162-3); // Adjust for {no_penentusahan}
                            $pdf->Write(0, $res['no_daftar_lama']);
                        }
                    }
                }

            }
        }
        else{
            echo json_encode(
                array(
                    "status"=> "failed", 
                    "message"=> "Failed to get the data"
                )
            ); 
        }

        $select_stmt->close();
        $pdf->Output('D', "filled_metrology_".$_GET['file']."_form.pdf");
    }
    else if($file == 'SIC' && $validator == 'DE METROLOGY'){
        $fillFile = $deFormPrefix.'SIC.pdf';

        $pdf = new PDFWithEllipse();
        $pageCount = $pdf->setSourceFile($fillFile);

        $select_stmt = $db->prepare("SELECT * FROM stamping A LEFT JOIN stamping_ext B ON A.id = B.stamp_id WHERE A.id = ?");
        // Check if the statement is prepared successfully
        if ($select_stmt) {
            // Bind variables to the prepared statement
            $select_stmt->bind_param('s', $id); // 'i' indicates the type of $id (integer)
            $select_stmt->execute();
            $result = $select_stmt->get_result();
            $message = '';

            if ($res = $result->fetch_assoc()) {
                $branch = null;
                $address1 = null;
                $address2 = null;
                $address3 = null;
                $address4 = null;
                $address5 = null;
                $pic = null;
                $pic_phone = null;

                if($res['branch'] != null && $res['branch'] != ''){
                    $branch = $res['branch'];
                    $branchQuery = "SELECT * FROM branches WHERE id = $branch";
                    $branchDetail = mysqli_query($db, $branchQuery);
                    $branchRow = mysqli_fetch_assoc($branchDetail);
                    
                    if(!empty($branchRow)){
                        $address1 = $branchRow['address'];
                        $address2 = $branchRow['address2'];
                        $address3 = $branchRow['address3'];
                        $address4 = $branchRow['address4'];
                        $address5 = $branchRow['address5'];
                        $pic = $branchRow['pic'];
                        $pic_phone = $branchRow['pic_contact'];
                    }
                }

                $capacityValue = null;
                $capacityDivision = null;
                $capacity = $res['capacity'];
                if($capacity != null && $capacity != ''){
                    $capacityQuery = "SELECT * FROM capacity WHERE id = $capacity";
                    $capacityDetail = mysqli_query($db, $capacityQuery);
                    $capacityRow = mysqli_fetch_assoc($capacityDetail);

                    if(!empty($capacityRow)){
                        $capacityValue = $capacityRow['capacity'] . searchUnitNameById($capacityRow['units'], $db);
                        $capacityDivision = $capacityRow['division'] . searchUnitNameById($capacityRow['division_unit'], $db);
                    }
                }

                if ($status == 'Complete'){
                    $actualPrintDate = date("d/m/Y", strtotime($res['stamping_date']));
                }

                for ($pageNo = 1; $pageNo <= $pageCount; $pageNo++) {
                    $templateId = $pdf->importPage($pageNo);
                    $size = $pdf->getTemplateSize($templateId);
                    $pdf->AddPage($size['orientation'], [$size['width'], $size['height']]);
                    $pdf->useTemplate($templateId);
                
                    // Fill in the fields for the current page
                    $pdf->SetFont('Arial', '', 10);
                    
                    // Example field placements for each page (you'll adjust these according to your PDF)
                    if ($pageNo == 1) {
                        // Fill in the fields at the appropriate positions
                        $pdf->SetFont('Arial', 'B', 10);
                        $pdf->SetXY(80.283, 51.668-2); // Adjust for Customer Name
                        $pdf->Write(0, searchCustNameById($res['customers'], $db));
                        $pdf->SetFont('Arial', '', 10);

                        $pdf->SetXY(15.608, 58.812-2); // Adjust for {3. Alamat Pemilik Address 2}
                        $pdf->Write(0, $address1 . ' ' .$address2);

                        $pdf->SetXY(15.608, 65.938-2); // Adjust for {3. Alamat Pemilik Address 2}
                        $pdf->Write(0, $address3 . ' ' .$address4);

                        $pdf->SetXY(15.608, 70.938-2); // Adjust for {3. Alamat Pemilik Address 2}
                        $pdf->Write(0, $address5);

                        $pdf->SetXY(28.149, 89); // Adjust for {Pembaik_name}
                        $pdf->Write(0, $compname);

                        $pdf->SetXY(35.469, 98.5); // Adjust for {No_Lesen}
                        $pdf->Write(0, $compcert);

                        $pdf->SetXY(125.122, 90.448-2); // Adjust for {Nama_Wakil_Pembaik}
                        $pdf->Write(0, searchStaffNameById($res['assignTo'], $db));

                        $pdf->SetXY(128.120, 98.5); // Adjust for {No_KP}
                        $pdf->Write(0, searchStaffICById($res['assignTo'], $db));

                        $pdf->SetXY(45.840, 110.045-1.5); // {Borang_e}
                        $pdf->Write(0, $res['borang_e']); 

                        $pdf->Image($tickImage, 174, 115.5, 6); // {Kegunaan_alat}

                        $pdf->SetXY(43.679, 130.241-2); // {model}
                        $pdf->Write(0, searchModelNameById($res['model'], $db));

                        $pdf->SetXY(85.840, 140.045-2); // {nilai_jangkaan_maksimum}
                        $pdf->Write(0, $res['nilai_jangkaan_maksimum']); 

                        # Adjust for {bahan_pembuat}
                        if ($res['bahan_pembuat'] == 'PANCALOGAM'){
                            $pdf->Image($tickImage, 65, 154.637, 6);
                        }elseif ($res['bahan_pembuat'] == 'LOGAM BERENAMEL'){
                            $pdf->Image($tickImage, 65, 164.637, 6);
                        }elseif ($res['bahan_pembuat'] == 'BESI BERSADUR'){
                            $pdf->Image($tickImage, 65, 174.637, 6);
                        }elseif ($res['bahan_pembuat'] == 'KACA'){
                            $pdf->Image($tickImage, 174, 154.637, 6);
                        }elseif ($res['bahan_pembuat'] == 'TEMBIKAR'){
                            $pdf->Image($tickImage, 174, 164.637, 6);
                        }elseif ($res['bahan_pembuat'] == 'KELULI'){
                            $pdf->Image($tickImage, 174, 174.637, 6);
                        }elseif ($res['bahan_pembuat'] == 'OTHER'){
                            $pdf->Image($tickImage, 65, 184, 6);
                            $pdf->SetXY(22.837, 192);
                            $pdf->Write(0, $res['bahan_pembuat_other']); 
                        }

                        if (isset($companySignature) && $companySignature!=null && $companySignature!=""){
                            $pdf->Image($companySignature, 125.664, 213.083, 41);  // Adjust for company signature
                        }

                        if ($res['stamping_type'] == 'RENEWAL'){
                            $pdf->SetXY(39.404, 211.388); // Adjust for {tarikh}
                            if (!empty($res['last_year_stamping_date'])){
                                $pdf->Write(0, date("d/m/Y", strtotime($res['last_year_stamping_date']))); 
                            } 

                            $pdf->SetXY(42.059, 224.213-2.5); // Adjust for {Cawangan}
                            $pdf->Write(0, searchStateNameById($res['cawangan'], $db));
    
                            $pdf->SetXY(56.846, 234.162-3); // Adjust for {no_penentusahan}
                            $pdf->Write(0, $res['no_daftar_lama']);
                        }
                    }
                }

            }
        }
        else{
            echo json_encode(
                array(
                    "status"=> "failed", 
                    "message"=> "Failed to get the data"
                )
            ); 
        }

        $select_stmt->close();
        $pdf->Output('D', "filled_".$deFormName."_".$_GET['file']."_form.pdf");
    }
    else if($file == 'BTU - (BOX)' && $validator == 'METROLOGY'){
        // Temporary directory to save individual PDFs
        $tempBtuBoxDir = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . 'btubox_tempujian';        
        if (!is_dir($tempBtuBoxDir)) {
            mkdir($tempBtuBoxDir, 0777, true);
        }

        $btuBoxFilePath = [];
        $fillFile = 'forms/Metrology/BU_FORM.pdf';

        $select_stmt = $db->prepare("SELECT * FROM stamping A LEFT JOIN stamping_ext B ON A.id = B.stamp_id WHERE A.id = ?");
        // Check if the statement is prepared successfully
        if ($select_stmt) {
            // Bind variables to the prepared statement
            $select_stmt->bind_param('s', $id); // 'i' indicates the type of $id (integer)
            $select_stmt->execute();
            $result = $select_stmt->get_result();
            $message = '';

            if ($res = $result->fetch_assoc()) {
                $btuBoxInfo = json_decode($res['btu_box_info'], true);
                $branch = null;
                $address1 = null;
                $address2 = null;
                $address3 = null;
                $address4 = null;
                $address5 = null;
                $pic = null;
                $pic_phone = null;

                if($res['branch'] != null && $res['branch'] != ''){
                    $branch = $res['branch'];
                    $branchQuery = "SELECT * FROM branches WHERE id = $branch";
                    $branchDetail = mysqli_query($db, $branchQuery);
                    $branchRow = mysqli_fetch_assoc($branchDetail);
                    
                    if(!empty($branchRow)){
                        $address1 = $branchRow['address'];
                        $address2 = $branchRow['address2'];
                        $address3 = $branchRow['address3'];
                        $address4 = $branchRow['address4'];
                        $address5 = $branchRow['address5'];
                        $pic = $branchRow['pic'];
                        $pic_phone = $branchRow['pic_contact'];
                    }
                }

                $capacityValue = null;
                $capacityDivision = null;
                $capacity = $res['capacity'];
                if($capacity != null && $capacity != ''){
                    $capacityQuery = "SELECT * FROM capacity WHERE id = $capacity";
                    $capacityDetail = mysqli_query($db, $capacityQuery);
                    $capacityRow = mysqli_fetch_assoc($capacityDetail);

                    if(!empty($capacityRow)){
                        $capacityValue = $capacityRow['capacity'] . searchUnitNameById($capacityRow['units'], $db);
                        $capacityDivision = $capacityRow['division'] . searchUnitNameById($capacityRow['division_unit'], $db);
                    }
                }

                if ($status == 'Complete'){
                    $actualPrintDate = date("d/m/Y", strtotime($res['stamping_date']));
                }

                if(count($btuBoxInfo) > 0){
                    foreach ($btuBoxInfo as $btuBox){
                        $pdf = new PDFWithEllipse();
                        $pageCount = $pdf->setSourceFile($fillFile);
                
                        for ($pageNo = 1; $pageNo <= $pageCount; $pageNo++) {
                            $templateId = $pdf->importPage($pageNo);
                            $size = $pdf->getTemplateSize($templateId);
                            $pdf->AddPage($size['orientation'], [$size['width'], $size['height']]);
                            $pdf->useTemplate($templateId);
                            $pdf->SetMargins(0, 0, 0); // Remove all margins
                        
                            // Fill in the fields for the current page
                            $pdf->SetFont('Arial', '', 10);
                            
                            // Example field placements for each page (you'll adjust these according to your PDF)
                            if ($pageNo == 1) {
                                // Fill in the fields at the appropriate positions
                                $pdf->SetXY(18, 68); 
                                $pdf->Write(0, $actualPrintDate);
        
                                $pdf->Image($tickImage, 88, 89, 6); 
        
                                $pdf->SetXY(135.902, 81.823-2); // Adjust for nama pembuat
                                $pdf->Write(0, searchCountryNameById($res['make_in'], $db)); 
        
                                $pdf->SetXY(124.182, 70.241-2); // Adjust for Jenama
                                $pdf->Write(0, searchBrandNameById($res['brand'], $db)); 
        
                                $pdf->SetXY(17.282, 124.716-2); // Adjust for Customer Name
                                $pdf->SetFont('Arial', 'B', 10);
                                $pdf->Write(0, searchCustNameById($res['customers'], $db));
                                $pdf->SetFont('Arial', '', 10);
        
                                $pdf->SetXY(17.282, 133.307-2); // Adjust for {3. Alamat Pemilik Address 1}
                                $pdf->Write(0, $address1);
        
                                $pdf->SetXY(17.282, 142.080-2); // Adjust for {3. Alamat Pemilik Address 2}
                                $pdf->Write(0, $address2);
                                
                                $pdf->SetXY(17.282, 149.871-2); // Adjust for {3. Alamat Pemilik Address 3}
                                $pdf->Write(0, $address3);
                                
                                $pdf->SetXY(17.282, 154.871-2); // Adjust for {3. Alamat Pemilik Address 4}
                                $pdf->Write(0, $address4);
                                
                                $pdf->SetXY(17.282, 159.871-2); // Adjust for {3. Alamat Pemilik Address 5}
                                $pdf->Write(0, $address5);
        
                                $pdf->SetXY(17.282, 166.599-2); // Adjust for {Company_Name}
                                $pdf->Write(0, $compname);
        
                                $pdf->SetXY(17.282, 179-2); // Adjust for {No_Lesen}
                                $pdf->Write(0, $compcert);
        
                                $pdf->SetXY(17.282, 191.873-2); // Adjust for {no_daftar}
                                $pdf->Write(0, $noDaftarSyarikat);
        
                                $pdf->SetXY(153.197, 162.163-2); // Adjust for {Penandaan Batu Ujian}
                                $pdf->Write(0, searchCapacityNameById($btuBox['penandaanBatuUjian'], $db));
        
                                $pdf->SetXY(131.197, 170.163-2); // Adjust for {Nilai Jangkaan}
                                $pdf->Write(0, searchCapacityNameById($capacity,$db));
        
                                $pdf->SetFillColor(255, 255, 255);  // cover up unneccesary text
                                $pdf->Rect(177.350, 170.163-4, 20, 7, 'F');
        
                                # Adjust for {Alat Type}
                                if ($btuBox['batuUjian'] == 'BESI_TUANGAN'){
                                    $pdf->Image($tickImage, 148.238+22, 108.866-6, 6);
                                }elseif ($btuBox['batuUjian'] == 'TEMBAGA'){
                                    $pdf->Image($tickImage, 148.238+22, 121.516-6, 6);
                                }elseif ($btuBox['batuUjian'] == 'NIKARAT'){
                                    $pdf->Image($tickImage, 148.238+22, 133.995-6, 6);
                                }elseif ($btuBox['batuUjian'] == 'OTHER'){
                                    $pdf->SetXY(128.526, 146.034-2); // Adjust for {Nilai Jangkaan}
                                    $pdf->Write(0, $btuBox['batuUjianLain']);                                 
                                    $pdf->Image($tickImage, 148.238+22, 146.034-4, 6);
                                }
        
                                // Adjust for {Keadaan Alat}
                                if ($res['stamping_type'] == 'NEW'){
                                    $pdf->Image($tickImage, 119.989+12, 187.292-5, 6); 
                                }elseif ($res['stamping_type'] == 'RENEWAL'){
                                    $pdf->Image($tickImage, 158.178+12, 187.292-5, 6);
                                }
        
                                if (isset($companySignature) && $companySignature!=null && $companySignature!=""){
                                    $pdf->Image($companySignature, 24.644, 215.922-4, 40.6);  // Adjust for company signature
                                }
        
                                if ($res['stamping_type'] == 'RENEWAL'){
                                    $pdf->SetXY(140.188, 215.438-2); // Adjust for {tarikh}
                                    if (!empty($res['last_year_stamping_date'])){
                                        $pdf->Write(0, date("d/m/Y", strtotime($res['last_year_stamping_date']))); 
                                    } 
        
                                    $pdf->SetXY(140.188, 224.002-2); // Adjust for {Cawangan}
                                    $pdf->Write(0, searchStateNameById($res['cawangan'], $db));
        
                                    $pdf->SetXY(118.188, 236.567-2); // Adjust for {no_penentusahan}
                                    $pdf->Write(0, $btuBox['batuDaftarLama']);
                                }
                            }
                        }

                        $fileName = "filled_metrology_".$_GET['file']."_form_{$btuBox['no']}.pdf"; 
                        $outputPath = $tempBtuBoxDir . DIRECTORY_SEPARATOR . $fileName;
                        $pdf->Output('F', $outputPath);
                        $btuBoxFilePath[] = $outputPath;
                    }
                }
            }
        }
        else{
            echo json_encode(
                array(
                    "status"=> "failed", 
                    "message"=> "Failed to get the data"
                )
            ); 
        }

        $select_stmt->close();

        // Merge the generated PDFs
        $mergedPdf = new PDFWithEllipse();

        foreach ($btuBoxFilePath as $file) {
            $pageCount = $mergedPdf->setSourceFile($file);

            for ($pageNo = 1; $pageNo <= $pageCount; $pageNo++) {
                $templateId = $mergedPdf->importPage($pageNo);
                $size = $mergedPdf->getTemplateSize($templateId);
                $mergedPdf->AddPage($size['orientation'], [$size['width'], $size['height']]);
                $mergedPdf->useTemplate($templateId);
            }
        }

        // Output the merged PDF
        $mergedPdf->Output('D', "filled_metrology_".$_GET['file']."_form.pdf");

        // Clean up temporary files
        foreach ($btuBoxFilePath as $file) {
            unlink($file);
        }
        rmdir($tempBtuBoxDir);
    }
    else if($file == 'BTU - (BOX)' && $validator == 'DE METROLOGY'){
        // Temporary directory to save individual PDFs
        $tempBtuBoxDir = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . 'btubox_tempujian';        
        if (!is_dir($tempBtuBoxDir)) {
            mkdir($tempBtuBoxDir, 0777, true);
        }

        $btuBoxFilePath = [];
        $fillFile = $deFormPrefix.'BTU.pdf';

        $select_stmt = $db->prepare("SELECT * FROM stamping A LEFT JOIN stamping_ext B ON A.id = B.stamp_id WHERE A.id = ?");
        // Check if the statement is prepared successfully
        if ($select_stmt) {
            // Bind variables to the prepared statement
            $select_stmt->bind_param('s', $id); // 'i' indicates the type of $id (integer)
            $select_stmt->execute();
            $result = $select_stmt->get_result();
            $message = '';

            if ($res = $result->fetch_assoc()) {
                $btuBoxInfo = json_decode($res['btu_box_info'], true);
                $branch = null;
                $address1 = null;
                $address2 = null;
                $address3 = null;
                $address4 = null;
                $address5 = null;
                $pic = null;
                $pic_phone = null;

                if($res['branch'] != null && $res['branch'] != ''){
                    $branch = $res['branch'];
                    $branchQuery = "SELECT * FROM branches WHERE id = $branch";
                    $branchDetail = mysqli_query($db, $branchQuery);
                    $branchRow = mysqli_fetch_assoc($branchDetail);
                    
                    if(!empty($branchRow)){
                        $address1 = $branchRow['address'];
                        $address2 = $branchRow['address2'];
                        $address3 = $branchRow['address3'];
                        $address4 = $branchRow['address4'];
                        $address5 = $branchRow['address5'];
                        $pic = $branchRow['pic'];
                        $pic_phone = $branchRow['pic_contact'];
                    }
                }

                $capacityValue = null;
                $capacityDivision = null;
                $capacity = $res['capacity'];
                if($capacity != null && $capacity != ''){
                    $capacityQuery = "SELECT * FROM capacity WHERE id = $capacity";
                    $capacityDetail = mysqli_query($db, $capacityQuery);
                    $capacityRow = mysqli_fetch_assoc($capacityDetail);

                    if(!empty($capacityRow)){
                        $capacityValue = $capacityRow['capacity'] . searchUnitNameById($capacityRow['units'], $db);
                        $capacityDivision = $capacityRow['division'] . searchUnitNameById($capacityRow['division_unit'], $db);
                    }
                }

                if ($status == 'Complete'){
                    $actualPrintDate = date("d/m/Y", strtotime($res['stamping_date']));
                }

                if(count($btuBoxInfo) > 0){
                    foreach ($btuBoxInfo as $btuBox){
                        $pdf = new PDFWithEllipse();
                        $pageCount = $pdf->setSourceFile($fillFile);
                        
                        for ($pageNo = 1; $pageNo <= $pageCount; $pageNo++) {
                            $templateId = $pdf->importPage($pageNo);
                            $size = $pdf->getTemplateSize($templateId);
                            $pdf->AddPage($size['orientation'], [$size['width'], $size['height']]);
                            $pdf->useTemplate($templateId);
                        
                            // Fill in the fields for the current page
                            $pdf->SetFont('Arial', '', 10);
                            
                            // Example field placements for each page (you'll adjust these according to your PDF)
                            if ($pageNo == 1) {
                                // Fill in the fields at the appropriate positions
                                $pdf->SetXY(60, 53); 
                                $pdf->Write(0, $actualPrintDate);
        
                                $pdf->Image($tickImage, 57.395+12, 73.823-5, 6); 
        
                                $pdf->SetXY(153.902, 73.823-2); // Adjust for nama pembuat
                                $pdf->Write(0, searchCountryNameById($res['make_in'], $db)); 
        
                                $pdf->SetXY(142.182, 64.241-2); // Adjust for Jenama
                                $pdf->Write(0, searchBrandNameById($res['brand'], $db)); 
        
                                $pdf->SetXY(19.282, 102.516-2); // Adjust for Customer Name
                                $pdf->SetFont('Arial', 'B', 10);
                                $pdf->Write(0, searchCustNameById($res['customers'], $db));
                                $pdf->SetFont('Arial', '', 10);
        
                                $pdf->SetXY(19.282, 107.307-2); // Adjust for {3. Alamat Pemilik Address 1}
                                $pdf->Write(0, $address1);
        
                                $pdf->SetXY(19.282, 112.080-2); // Adjust for {3. Alamat Pemilik Address 2}
                                $pdf->Write(0, $address2);
                                
                                $pdf->SetXY(19.282, 116.871-2); // Adjust for {3. Alamat Pemilik Address 3 & 4}
                                $pdf->Write(0, $address3);
                                
                                $pdf->SetXY(19.282, 121-2); // Adjust for {3. Alamat Pemilik Address 3 & 4}
                                $pdf->Write(0, $address4);
                                
                                $pdf->SetXY(19.282, 124.871-2); // Adjust for {3. Alamat Pemilik Address 3 & 4}
                                $pdf->Write(0, $address5);
        
                                $pdf->SetXY(19.282, 136.599-2); // Adjust for {Company_Name}
                                $pdf->Write(0, $compname);
        
                                $pdf->SetXY(19.282, 155.728-2); // Adjust for {No_Lesen}
                                $pdf->Write(0, $compcert);
        
                                $pdf->SetXY(175.204, 136.599-2); // Adjust for {Penandaan Batu Ujian}
                                $pdf->Write(0, searchCapacityNameById($btuBox['penandaanBatuUjian'], $db));
        
                                $pdf->SetXY(149.197, 146.163-2); // Adjust for {Nilai Jangkaan}
                                $pdf->Write(0, searchCapacityNameById($capacity,$db));
        
                                $pdf->SetFillColor(255, 255, 255);  // cover up unneccesary text
                                $pdf->Rect(185.350, 146.163-4, 30, 7, 'F');
        
                                # Adjust for {Alat Type}
                                if ($btuBox['batuUjian'] == 'BESI_TUANGAN'){
                                    $pdf->Image($tickImage, 154.238+22, 92.866-5, 6);
                                }elseif ($btuBox['batuUjian'] == 'TEMBAGA'){
                                    $pdf->Image($tickImage, 154.238+22, 102.516-5, 6);
                                }elseif ($btuBox['batuUjian'] == 'NIKARAT'){
                                    $pdf->Image($tickImage, 154.238+22, 111.995-5, 6);
                                }elseif ($btuBox['batuUjian'] == 'OTHER'){
                                    $pdf->SetXY(135.526, 127.034-2); // Adjust for {Nilai Jangkaan}
                                    $pdf->Write(0, $btuBox['batuUjianLain']);                                 
                                    $pdf->Image($tickImage, 154.238+22, 127.034-5, 6);
                                }
                                 
                                $pdf->SetXY(19.282, 174.873-2); // Adjust for {no_daftar}
                                $pdf->Write(0, $noDaftarSyarikat);
        
                                // Adjust for {Keadaan Alat}
                                if ($res['stamping_type'] == 'NEW'){
                                    $pdf->Image($tickImage, 127.989+12, 165.292-5, 6); 
                                }elseif ($res['stamping_type'] == 'RENEWAL'){
                                    $pdf->Image($tickImage, 164.178+12, 165.292-5, 6);
                                }
        
                                if (isset($companySignature) && $companySignature!=null && $companySignature!=""){
                                    $pdf->Image($companySignature, 21.644, 196.922-4, 40.6);  // Adjust for company signature
                                }
        
                                if ($res['stamping_type'] == 'RENEWAL'){
                                    $pdf->SetXY(148.188, 184.438-2); // Adjust for {tarikh}
                                    if (!empty($res['last_year_stamping_date'])){
                                        $pdf->Write(0, date("d/m/Y", strtotime($res['last_year_stamping_date']))); 
                                    } 
        
                                    $pdf->SetXY(155.596, 194.002-2); // Adjust for {Cawangan}
                                    $pdf->Write(0, searchStateNameById($res['cawangan'], $db));
        
                                    $pdf->SetXY(168.805, 203.567-2); // Adjust for {no_penentusahan}
                                    $pdf->Write(0, $btuBox['batuDaftarLama']);
                                }
                            }
                        }
    
                        $fileName = "filled_".$deFormName."_".$_GET['file']."_form_{$btuBox['no']}.pdf"; 
                        $outputPath = $tempBtuBoxDir . DIRECTORY_SEPARATOR . $fileName;
                        $pdf->Output('F', $outputPath);
                        $btuBoxFilePath[] = $outputPath;
                    }
                }
            }
        }
        else{
            echo json_encode(
                array(
                    "status"=> "failed", 
                    "message"=> "Failed to get the data"
                )
            ); 
        }

        $select_stmt->close();

        // Merge the generated PDFs
        $mergedPdf = new PDFWithEllipse();

        foreach ($btuBoxFilePath as $file) {
            $pageCount = $mergedPdf->setSourceFile($file);

            for ($pageNo = 1; $pageNo <= $pageCount; $pageNo++) {
                $templateId = $mergedPdf->importPage($pageNo);
                $size = $mergedPdf->getTemplateSize($templateId);
                $mergedPdf->AddPage($size['orientation'], [$size['width'], $size['height']]);
                $mergedPdf->useTemplate($templateId);
            }
        }

        // Output the merged PDF
        $mergedPdf->Output('D', "filled_".$deFormName."_".$_GET['file']."_form.pdf");

        // Clean up temporary files
        foreach ($btuBoxFilePath as $file) {
            unlink($file);
        }
        rmdir($tempBtuBoxDir);
    }
    else if($file == 'ATL' && $validator == 'METROLOGY'){
        $fillFile = 'forms/Metrology/LITENG_FORM.pdf';

        $pdf = new PDFWithEllipse();

        $pageCount = $pdf->setSourceFile($fillFile);

        $select_stmt = $db->prepare("SELECT * FROM stamping A LEFT JOIN stamping_ext B ON A.id = B.stamp_id WHERE A.id = ?");
        // Check if the statement is prepared successfully
        if ($select_stmt) {
            // Bind variables to the prepared statement
            $select_stmt->bind_param('s', $id); // 'i' indicates the type of $id (integer)
            $select_stmt->execute();
            $result = $select_stmt->get_result();
            $message = '';

            if ($res = $result->fetch_assoc()) {
                $branch = null;
                $address1 = null;
                $address2 = null;
                $address3 = null;
                $address4 = null;
                $address5 = null;
                $pic = null;
                $pic_phone = null;

                if($res['branch'] != null && $res['branch'] != ''){
                    $branch = $res['branch'];
                    $branchQuery = "SELECT * FROM branches WHERE id = $branch";
                    $branchDetail = mysqli_query($db, $branchQuery);
                    $branchRow = mysqli_fetch_assoc($branchDetail);
                    
                    if(!empty($branchRow)){
                        $address1 = $branchRow['address'];
                        $address2 = $branchRow['address2'];
                        $address3 = $branchRow['address3'];
                        $address4 = $branchRow['address4'];
                        $address5 = $branchRow['address5'];
                        $pic = $branchRow['pic'];
                        $pic_phone = $branchRow['pic_contact'];
                    }
                }

                $capacityValue = null;
                $capacityDivision = null;
                $capacity = $res['capacity'];
                if($capacity != null && $capacity != ''){
                    $capacityQuery = "SELECT * FROM capacity WHERE id = $capacity";
                    $capacityDetail = mysqli_query($db, $capacityQuery);
                    $capacityRow = mysqli_fetch_assoc($capacityDetail);

                    if(!empty($capacityRow)){
                        $capacityValue = $capacityRow['capacity'] . searchUnitNameById($capacityRow['units'], $db);
                        $capacityDivision = $capacityRow['division'] . searchUnitNameById($capacityRow['division_unit'], $db);
                    }
                }

                if ($status == 'Complete'){
                    $actualPrintDate = date("d/m/Y", strtotime($res['stamping_date']));
                }

                for ($pageNo = 1; $pageNo <= $pageCount; $pageNo++) {
                    $templateId = $pdf->importPage($pageNo);
                    $size = $pdf->getTemplateSize($templateId);
                    $pdf->AddPage($size['orientation'], [$size['width'], $size['height']]);
                    $pdf->useTemplate($templateId);
                    $pdf->SetMargins(0, 0, 0); // Remove all margins
                
                    // Fill in the fields for the current page
                    $pdf->SetFont('Arial', '', 10);
                    
                    // Example field placements for each page (you'll adjust these according to your PDF)
                    if ($pageNo == 1) {
                        $pdf->SetXY(74, 53.382); // Adjust for Customer Name
                        $pdf->Write(0, searchCustNameById($res['customers'], $db). ', ' . $address1 . ' ' . $address2);

                        $pdf->SetXY(74, 58); // Adjust for Customer Name
                        $pdf->Write(0, $address3 . ' ' . $address4);

                        $pdf->SetXY(74, 62); // Adjust for Customer Name
                        $pdf->Write(0, $address5);

                        $pdf->SetXY(49, 66); // Adjust for {No_Lesen}
                        $pdf->Write(0, $compcert);

                        $pdf->SetXY(88, 66); // Adjust for {No_Lesen}
                        $pdf->Write(0, $capacityValue);

                        $pdf->SetXY(44, 74); // Adjust for nama pembuat
                        $pdf->Write(0, searchCountryNameById($res['make_in'], $db)); 

                        // Adjust for {Keadaan Alat}
                        if ($res['stamping_type'] == 'NEW'){
                            $pdf->Image($tickImage, 108, 67, 6); 
                        }elseif ($res['stamping_type'] == 'RENEWAL'){
                            $pdf->Image($tickImage, 135, 67, 6);
                        }

                        if ($res['stamping_type'] == 'RENEWAL'){
                            $pdf->SetXY(60, 85); // Adjust for {tarikh}
                            if (!empty($res['last_year_stamping_date'])){
                                $pdf->Write(0, date("d/m/Y", strtotime($res['last_year_stamping_date']))); 
                            } 

                            $pdf->SetXY(60, 90); // Adjust for {Cawangan}
                            $pdf->Write(0, searchStateNameById($res['cawangan'], $db));

                            $pdf->SetXY(70, 94); // Adjust for {no_penentusahan}
                            $pdf->Write(0, $res['no_daftar_lama']);
                        }
                        
                        $pdf->Image($tickImage, 166, 111, 6); 
                        $pdf->Image($tickImage, 166, 119, 6); 
                        $pdf->Image($tickImage, 166, 127, 6); 
                        $pdf->Image($tickImage, 166, 135, 6); 
                        $pdf->Image($tickImage, 166, 143, 6); 
                        $pdf->Image($tickImage, 166, 156, 6); 
                        $pdf->Image($tickImage, 166, 168, 6); 
                        $pdf->Image($tickImage, 166, 176, 6); 
                    }
                }

            }
        }
        else{
            echo json_encode(
                array(
                    "status"=> "failed", 
                    "message"=> "Failed to get the data"
                )
            ); 
        }

        $select_stmt->close();
        $pdf->Output('D', "filled_metrology_".$_GET['file']."_form.pdf");
    }
    else if($file == 'ATL' && $validator == 'DE METROLOGY'){
        $fillFile = $deFormPrefix.'ATL.pdf';

        $pdf = new PDFWithEllipse();
        $pageCount = $pdf->setSourceFile($fillFile);

        $select_stmt = $db->prepare("SELECT * FROM stamping A LEFT JOIN stamping_ext B ON A.id = B.stamp_id WHERE A.id = ?");
        // Check if the statement is prepared successfully
        if ($select_stmt) {
            // Bind variables to the prepared statement
            $select_stmt->bind_param('s', $id); // 'i' indicates the type of $id (integer)
            $select_stmt->execute();
            $result = $select_stmt->get_result();
            $message = '';

            if ($res = $result->fetch_assoc()) {
                $branch = null;
                $address1 = null;
                $address2 = null;
                $address3 = null;
                $address4 = null;
                $address5 = null;
                $pic = null;
                $pic_phone = null;

                if($res['branch'] != null && $res['branch'] != ''){
                    $branch = $res['branch'];
                    $branchQuery = "SELECT * FROM branches WHERE id = $branch";
                    $branchDetail = mysqli_query($db, $branchQuery);
                    $branchRow = mysqli_fetch_assoc($branchDetail);
                    
                    if(!empty($branchRow)){
                        $address1 = $branchRow['address'];
                        $address2 = $branchRow['address2'];
                        $address3 = $branchRow['address3'];
                        $address4 = $branchRow['address4'];
                        $address5 = $branchRow['address5'];
                        $pic = $branchRow['pic'];
                        $pic_phone = $branchRow['pic_contact'];
                    }
                }

                $capacityValue = null;
                $capacityDivision = null;
                $capacity = $res['capacity'];
                if($capacity != null && $capacity != ''){
                    $capacityQuery = "SELECT * FROM capacity WHERE id = $capacity";
                    $capacityDetail = mysqli_query($db, $capacityQuery);
                    $capacityRow = mysqli_fetch_assoc($capacityDetail);

                    if(!empty($capacityRow)){
                        $capacityValue = $capacityRow['capacity'] . searchUnitNameById($capacityRow['units'], $db);
                        $capacityDivision = $capacityRow['division'] . searchUnitNameById($capacityRow['division_unit'], $db);
                    }
                }

                if ($status == 'Complete'){
                    $actualPrintDate = date("d/m/Y", strtotime($res['stamping_date']));
                }

                for ($pageNo = 1; $pageNo <= $pageCount; $pageNo++) {
                    $templateId = $pdf->importPage($pageNo);
                    $size = $pdf->getTemplateSize($templateId);
                    $pdf->AddPage($size['orientation'], [$size['width'], $size['height']]);
                    $pdf->useTemplate($templateId);
                
                    // Fill in the fields for the current page
                    $pdf->SetFont('Arial', '', 10);
                    
                    // Example field placements for each page (you'll adjust these according to your PDF)
                    if ($pageNo == 1) {
                        // Fill in the fields at the appropriate positions
                        $pdf->SetXY(70, 61); // Adjust for Customer Name
                        $pdf->Write(0, searchCustNameById($res['customers'], $db));

                        $pdf->SetFont('Arial', '', 10);
                        $pdf->SetXY(15, 67); // Adjust for Customer Address
                        $pdf->Write(0, $address2 . ' ' . $address3);

                        $pdf->SetXY(15, 73); // Adjust for Customer Address
                        $pdf->Write(0, $address3 . ' ' . $address4);

                        $pdf->SetXY(15, 77); // Adjust for Customer Address
                        $pdf->Write(0, $address5);

                        $pdf->SetXY(50, 80.5); // Adjust for {No_Lesen}
                        $pdf->Write(0, $compcert);

                        $pdf->SetXY(40, 106); // Adjust for {Capacity}
                        $pdf->Write(0, $capacityValue);

                        // Adjust for {Keadaan Alat}
                        if ($res['stamping_type'] == 'NEW'){
                            $pdf->Image($tickImage, 39, 94, 6); 
                        }elseif ($res['stamping_type'] == 'RENEWAL'){
                            $pdf->Image($tickImage, 65, 93, 6);
                        }

                        if ($res['stamping_type'] == 'RENEWAL'){
                            $pdf->SetXY(150, 88.5); // Adjust for {tarikh}
                            if (!empty($res['last_year_stamping_date'])){
                                $pdf->Write(0, date("d/m/Y", strtotime($res['last_year_stamping_date']))); 
                            } 

                            $pdf->SetXY(157, 97); // Adjust for {Cawangan}
                            $pdf->Write(0, searchStateNameById($res['cawangan'], $db));

                            $pdf->SetXY(168, 106); // Adjust for {no_penentusahan}
                            $pdf->Write(0, $res['no_daftar_lama']);
                        }

                        $pdf->Image($tickImage, 158, 125, 6); 
                        $pdf->Image($tickImage, 158, 136, 6); 
                        $pdf->Image($tickImage, 158, 148, 6); 
                        $pdf->Image($tickImage, 158, 160, 6); 
                        $pdf->Image($tickImage, 158, 172, 6); 
                        $pdf->Image($tickImage, 158, 192, 6); 
                        $pdf->Image($tickImage, 158, 207, 6);
                        $pdf->Image($tickImage, 158, 218, 6);
                    }
                }

            }
        }
        else{
            echo json_encode(
                array(
                    "status"=> "failed", 
                    "message"=> "Failed to get the data"
                )
            ); 
        }

        $select_stmt->close();
        $pdf->Output('D', "filled_".$deFormName."_".$_GET['file']."_form.pdf");
    }

    $db->close();
}
else{
    echo json_encode(
        array(
            "status"=> "failed", 
            "message"=> "Please fill in all the fields"
        )
    ); 
}

?>