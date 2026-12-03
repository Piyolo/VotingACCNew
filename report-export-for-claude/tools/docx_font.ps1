param([string]$Path)

Add-Type -AssemblyName System.IO.Compression.FileSystem
$zip = [System.IO.Compression.ZipFile]::OpenRead($Path)
$entry = $zip.GetEntry('word/document.xml')
$reader = New-Object System.IO.StreamReader($entry.Open())
$xml = $reader.ReadToEnd()
$reader.Dispose(); $zip.Dispose()

$doc = [xml]$xml
$ns = New-Object System.Xml.XmlNamespaceManager($doc.NameTable)
$ns.AddNamespace('w', 'http://schemas.openxmlformats.org/wordprocessingml/2006/main')
$W = 'http://schemas.openxmlformats.org/wordprocessingml/2006/main'

# paragraph-level run fonts and sizes
$fonts = @{}
foreach ($r in $doc.SelectNodes('//w:r', $ns)) {
    $f = $r.SelectSingleNode('./w:rPr/w:rFonts/@w:ascii', $ns)
    $sz = $r.SelectSingleNode('./w:rPr/w:sz/@w:val', $ns)
    $txt = (($r.SelectNodes('./w:t', $ns) | ForEach-Object { $_.'#text' }) -join '')
    if ([string]::IsNullOrWhiteSpace($txt)) { continue }
    $fname = if ($f) { $f.Value } else { '(inherit)' }
    $size = if ($sz) { [math]::Round([int]$sz.Value / 2) } else { '(inherit)' }
    $key = "$fname @ ${size}pt"
    if (-not $fonts.ContainsKey($key)) { $fonts[$key] = @() }
    if ($fonts[$key].Count -lt 3) { $fonts[$key] += $txt }
}
foreach ($k in ($fonts.Keys | Sort-Object)) {
    Write-Output "$k :: $($fonts[$k] -join ' | ')"
}

# section page margins
foreach ($m in $doc.SelectNodes('//w:sectPr/w:pgMar', $ns)) {
    $top = $m.GetAttribute('top', $W); $left = $m.GetAttribute('left', $W)
    $right = $m.GetAttribute('right', $W); $bottom = $m.GetAttribute('bottom', $W)
    Write-Output "page margins twips: top=$top left=$left right=$right bottom=$bottom"
}
