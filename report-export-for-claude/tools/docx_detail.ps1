param([string]$Path)

Add-Type -AssemblyName System.IO.Compression.FileSystem
$zip = [System.IO.Compression.ZipFile]::OpenRead($Path)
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
    if ($i -gt 12) { break }
    if ($node.LocalName -eq 'p') {
        $txt = (($node.SelectNodes('.//w:t', $ns) | ForEach-Object { $_.'#text' }) -join '')
        Write-Output "=== P$i '$txt'"
        $pPr = $node.SelectSingleNode('./w:pPr', $ns)
        if ($pPr) { Write-Output ("  pPr: " + $pPr.OuterXml) }
        # run-level border / shading on any run
        foreach ($r in $node.SelectNodes('.//w:r', $ns)) {
            $rPr = $r.SelectSingleNode('./w:rPr', $ns)
            $rt = (($r.SelectNodes('./w:t', $ns) | ForEach-Object { $_.'#text' }) -join '')
            if ($rPr -and ($rPr.SelectSingleNode('./w:bdr', $ns) -or $rPr.SelectSingleNode('./w:shd', $ns))) {
                Write-Output ("  run rPr(borders/shd) '$rt': " + $rPr.OuterXml)
            }
        }
        $drawing = $node.SelectSingleNode('.//wp:inline|.//wp:anchor', $ns)
        if ($drawing) {
            Write-Output ("  drawing: " + $drawing.OuterXml.Substring(0, [Math]::Min(700, $drawing.OuterXml.Length)))
        }
    }
}

# section-level page borders (a line around/inside the page)
foreach ($sp in $doc.SelectNodes('//w:sectPr', $ns)) {
    $pb = $sp.SelectSingleNode('./w:pgBorders', $ns)
    if ($pb) { Write-Output ("pgBorders: " + $pb.OuterXml) } else { Write-Output "pgBorders: (none)" }
    $sz = $sp.SelectSingleNode('./w:pgSz', $ns)
    if ($sz) { Write-Output ("pgSz w=" + $sz.GetAttribute('w', 'http://schemas.openxmlformats.org/wordprocessingml/2006/main') + " h=" + $sz.GetAttribute('h', 'http://schemas.openxmlformats.org/wordprocessingml/2006/main')) }
}

# any horizontal-rule style paragraphs or frame paragraphs
$hr = $doc.SelectNodes('//w:p[w:pPr/w:framePr or w:pPr/w:pBdr]', $ns)
Write-Output ("frame/border paragraphs: " + $hr.Count)
