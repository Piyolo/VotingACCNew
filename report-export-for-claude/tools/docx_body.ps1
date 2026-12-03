param([string]$Path, [string]$OutDir)

Add-Type -AssemblyName System.IO.Compression.FileSystem
$zip = [System.IO.Compression.ZipFile]::OpenRead($Path)

# extract media
foreach ($e in $zip.Entries) {
    if ($e.FullName -like 'word/media/*' -and $e.Name) {
        $dest = Join-Path $OutDir $e.Name
        [System.IO.Compression.ZipFileExtensions]::ExtractToFile($e, $dest, $true)
        Write-Output "extracted: $dest"
    }
}

$docXml = $null
$de = $zip.GetEntry('word/document.xml')
$dr = New-Object System.IO.StreamReader($de.Open())
$docXml = $dr.ReadToEnd(); $dr.Dispose()
$zip.Dispose()

$doc = [xml]$docXml
$ns = New-Object System.Xml.XmlNamespaceManager($doc.NameTable)
$ns.AddNamespace('w', 'http://schemas.openxmlformats.org/wordprocessingml/2006/main')
$ns.AddNamespace('a', 'http://schemas.openxmlformats.org/drawingml/2006/main')
$ns.AddNamespace('r', 'http://schemas.openxmlformats.org/officeDocument/2006/relationships')
$ns.AddNamespace('wp', 'http://schemas.openxmlformats.org/drawingml/2006/wordprocessingDrawing')

$body = $doc.SelectSingleNode('//w:body', $ns)
$i = 0
foreach ($node in $body.ChildNodes) {
    $i++
    if ($node.LocalName -eq 'p') {
        $txt = (($node.SelectNodes('.//w:t', $ns) | ForEach-Object { $_.'#text' }) -join '')
        $img = $node.SelectSingleNode('.//a:blip', $ns)
        $tag = ''
        if ($img) {
            $rid = $img.GetAttribute('embed', 'http://schemas.openxmlformats.org/officeDocument/2006/relationships')
            $tag = " [IMAGE $rid]"
        }
        $jc = $node.SelectSingleNode('./w:pPr/w:jc', $ns)
        $align = if ($jc) { $jc.GetAttribute('val', $NSNS) } else { '' }
        $sz = $node.SelectSingleNode('.//w:sz', $ns)
        $sizePt = if ($sz) { [int]$sz.GetAttribute('val', 'http://schemas.openxmlformats.org/wordprocessingml/2006/main') / 2 } else { '' }
        $b = $node.SelectSingleNode('.//w:b', $ns)
        $bold = if ($b) { 'B' } else { '' }
        $caps = $node.SelectSingleNode('.//w:caps', $ns)
        $capTag = if ($caps) { 'CAPS' } else { '' }
        if ([string]::IsNullOrWhiteSpace($txt) -and -not $img) {
            Write-Output ("{0,3}. P (blank) align={1} sz={2}pt {3}{4}" -f $i, $align, $sizePt, $bold, $capTag)
        } else {
            Write-Output ("{0,3}. P '{1}' align={2} sz={3}pt {4}{5}{6}" -f $i, $txt, $align, $sizePt, $bold, $capTag, $tag)
        }
    } elseif ($node.LocalName -eq 'tbl') {
        $rows = $node.SelectNodes('./w:tr', $ns).Count
        $firstCells = @()
        $tr = $node.SelectSingleNode('./w:tr', $ns)
        if ($tr) { foreach ($tc in $tr.SelectNodes('./w:tc', $ns)) { $firstCells += (($tc.SelectNodes('.//w:t', $ns) | ForEach-Object { $_.'#text' }) -join '') } }
        Write-Output ("{0,3}. TABLE rows={1} firstRow=[{2}]" -f $i, $rows, ($firstCells -join ' | '))
    } else {
        Write-Output ("{0,3}. {1}" -f $i, $node.LocalName)
    }
}
