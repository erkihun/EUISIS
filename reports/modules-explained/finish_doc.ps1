# Fills the contents table of the module description document and exports a PDF (needs Microsoft Word).
$here = Split-Path -Parent $MyInvocation.MyCommand.Path
$docx = Join-Path $here 'Agelgay_Modules_Description_Amharic.docx'
$pdf = Join-Path $here 'Agelgay_Modules_Description_Amharic.pdf'
$w = New-Object -ComObject Word.Application
$w.Visible = $false
$w.DisplayAlerts = 0
$d = $w.Documents.Open($docx, $false, $false, $false)
$d.TablesOfContents.Item(1).Update()
$d.Save()
$d.ExportAsFixedFormat($pdf, 17)
"pages: " + $d.ComputeStatistics(2)
$d.Close()
if ($w.Documents.Count -eq 0) { $w.Quit() }

