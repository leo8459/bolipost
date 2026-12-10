$ErrorActionPreference = 'Stop'

$buildDir = Split-Path -Parent $MyInvocation.MyCommand.Path
$projectDir = (Resolve-Path (Join-Path $buildDir '..\..')).Path
$coverPath = Join-Path $buildDir 'cover.png'
$logoPath = Join-Path $projectDir 'public\images\correos-de-bolivia-logo.png'
$finalPath = Join-Path $projectDir 'outputs\Metricas_Uso_Bolipost_2026_Explicado_5Indicadores_RankingUsuarios.pptx'
$renderDir = Join-Path $buildDir 'renders-explained-5-indicators-user-ranking'

if (-not (Test-Path -LiteralPath $coverPath)) { throw 'Cover image is missing.' }
if (-not (Test-Path -LiteralPath $logoPath)) { throw 'Correos de Bolivia logo is missing.' }
if (Test-Path -LiteralPath $finalPath) { throw 'Output file already exists.' }
New-Item -ItemType Directory -Path $renderDir -Force | Out-Null

$W = 960.0
$H = 540.0
$C = @{
    Navy = 0x003B2A16
    Blue = 0x00934E1D
    Red = 0x001E1CEB
    Green = 0x00468E14
    Yellow = 0x0045C8F1
    Text = 0x002D2A22
    Muted = 0x006D6962
    Track = 0x00F0E9E3
    Rule = 0x00E5DED7
    White = 0x00FFFFFF
    Pale = 0x00F8F5F0
    PaleBlue = 0x00F3EEE7
}

function Add-Rect {
    param($Slide, [double]$X, [double]$Y, [double]$Width, [double]$Height, [int]$Color, [double]$Transparency = 0)
    $shape = $Slide.Shapes.AddShape(1, $X, $Y, $Width, $Height)
    $shape.Fill.Solid()
    $shape.Fill.ForeColor.RGB = $Color
    if ($Transparency -gt 0) { $shape.Fill.Transparency = $Transparency }
    $shape.Line.Visible = 0
    return $shape
}

function Add-Text {
    param(
        $Slide,
        [string]$Text,
        [double]$X,
        [double]$Y,
        [double]$Width,
        [double]$Height,
        [double]$FontSize = 14,
        [int]$Color = 0x002D2A22,
        [bool]$Bold = $false,
        [int]$Alignment = 1,
        [string]$Name = 'Text'
    )
    $shape = $Slide.Shapes.AddTextbox(1, $X, $Y, $Width, $Height)
    $shape.Name = $Name
    $shape.Fill.Visible = 0
    $shape.Line.Visible = 0
    $shape.TextFrame.MarginLeft = 0
    $shape.TextFrame.MarginRight = 0
    $shape.TextFrame.MarginTop = 0
    $shape.TextFrame.MarginBottom = 0
    $shape.TextFrame.WordWrap = -1
    $shape.TextFrame.AutoSize = 0
    $shape.TextFrame.VerticalAnchor = 1
    $range = $shape.TextFrame.TextRange
    $range.Text = $Text
    $range.Font.Name = 'Arial'
    $range.Font.Size = $FontSize
    $range.Font.Color.RGB = $Color
    $range.Font.Bold = if ($Bold) { -1 } else { 0 }
    $range.ParagraphFormat.Alignment = $Alignment
    $range.ParagraphFormat.SpaceAfter = 0
    $range.ParagraphFormat.SpaceBefore = 0
    return $shape
}

function Add-Logo {
    param($Slide, [double]$X, [double]$Y, [double]$Width, [double]$Height)
    $picture = $Slide.Shapes.AddPicture($logoPath, 0, -1, $X, $Y, $Width, $Height)
    try { $picture.AlternativeText = 'Correos de Bolivia' } catch { }
    return $picture
}

function Add-Footer {
    param($Slide, [int]$PageNumber, [string]$SourceText)
    Add-Rect $Slide 52 489 856 1 $C.Rule | Out-Null
    Add-Logo $Slide 52 496 82 27 | Out-Null
    Add-Text $Slide $SourceText 146 499 718 22 8.5 $C.Muted $false 1 'Source' | Out-Null
    Add-Text $Slide ('{0:D2} / 10' -f $PageNumber) 883 499 34 20 9 $C.Muted $false 3 'Slide number' | Out-Null
}

function Add-BodySlide {
    param($Presentation, [string]$Title, [string]$Subtitle)
    $slide = $Presentation.Slides.Add($Presentation.Slides.Count + 1, 12)
    $slide.FollowMasterBackground = 0
    $slide.Background.Fill.Solid()
    $slide.Background.Fill.ForeColor.RGB = $C.White
    Add-Rect $slide 52 34 34 5 $C.Red | Out-Null
    Add-Text $slide $Title 52 49 850 40 27 $C.Navy $true 1 'Title' | Out-Null
    Add-Text $slide $Subtitle 52 91 850 24 13.5 $C.Muted $false 1 'Subtitle' | Out-Null
    return $slide
}

function Add-BarRows {
    param(
        $Slide,
        [object[]]$Items,
        [double]$MaxValue,
        [double]$StartY,
        [double]$RowStep,
        [double]$BarX,
        [double]$BarWidth,
        [double]$ValueX,
        [double]$ShareX = 0,
        [bool]$ShowShare = $false,
        [bool]$HighlightFirst = $true
    )
    for ($i = 0; $i -lt $Items.Count; $i++) {
        $item = $Items[$i]
        $rowY = $StartY + ($i * $RowStep)
        Add-Text $Slide $item.Label 58 ($rowY - 3) ($BarX - 72) 24 12.5 $C.Text ($i -eq 0) 1 'Chart label' | Out-Null
        Add-Rect $Slide $BarX ($rowY + 2) $BarWidth 15 $C.Track | Out-Null
        $scaledWidth = [Math]::Max(5, [Math]::Round($BarWidth * ($item.Value / $MaxValue), 0))
        $barColor = if ($i -eq 0 -and $HighlightFirst) { $C.Red } else { $C.Blue }
        Add-Rect $Slide $BarX ($rowY + 2) $scaledWidth 15 $barColor | Out-Null
        Add-Text $Slide $item.CountText $ValueX ($rowY - 3) 78 24 12.5 $C.Text $true 3 'Chart value' | Out-Null
        if ($ShowShare) {
            Add-Text $Slide $item.Share $ShareX ($rowY - 3) 72 24 12 $C.Muted $false 3 'Chart share' | Out-Null
        }
    }
}

function Set-SpeakerNotes {
    param($Slide, [string]$Cue, [string[]]$Sources)
    try {
        $notesShape = $Slide.NotesPage.Shapes.Placeholders(2)
        $range = $notesShape.TextFrame.TextRange
        $sourceText = $Sources -join "`r"
        $range.Text = "Notas`r$Cue`r`rFuentes`r$sourceText"
        $range.Font.Name = 'Arial'
        $range.Font.Size = 12
        $range.Font.Color.RGB = $C.Text
        $range.ParagraphFormat.SpaceAfter = 4
        $range.Paragraphs(1).Font.Bold = -1
        $range.Paragraphs(4).Font.Bold = -1
        $range.Paragraphs(2).ParagraphFormat.Bullet.Visible = -1
        for ($p = 5; $p -le (4 + $Sources.Count); $p++) {
            $range.Paragraphs($p).ParagraphFormat.Bullet.Visible = -1
        }
    } catch {
        Write-Warning ('Could not add speaker notes: ' + $_.Exception.Message)
    }
}

$presentation = $null
$powerPoint = $null
try {
    $powerPoint = New-Object -ComObject PowerPoint.Application
    $powerPoint.Visible = -1
    $powerPoint.DisplayAlerts = 1
    $presentation = $powerPoint.Presentations.Add()
    try { $powerPoint.ActiveWindow.WindowState = 2 } catch { }
    while ($presentation.Slides.Count -gt 0) { $presentation.Slides.Item(1).Delete() }
    $presentation.PageSetup.SlideWidth = $W
    $presentation.PageSetup.SlideHeight = $H

    # Cover
    $cover = $presentation.Slides.Add(1, 12)
    $cover.FollowMasterBackground = 0
    $cover.Background.Fill.Solid()
    $cover.Background.Fill.ForeColor.RGB = $C.Navy
    $coverImage = $cover.Shapes.AddPicture($coverPath, 0, -1, 0, 0, $W, $H)
    try { $coverImage.AlternativeText = 'Ilustración editorial de una ruta postal y centro de clasificación' } catch { }
    Add-Rect $cover 0 0 520 $H $C.Navy 0.18 | Out-Null
    Add-Text $cover 'EXPOSICIÓN DEL SISTEMA' 58 102 390 22 12 $C.Yellow $true 1 'Kicker' | Out-Null
    Add-Text $cover "Métricas de uso`ndel sistema Bolipost" 58 146 430 122 35 $C.White $true 1 'Title' | Out-Null
    Add-Text $cover 'Qué hace, cómo se usa y qué muestran sus registros' 58 288 460 48 16 $C.White $false 1 'Subtitle' | Out-Null
    Add-Text $cover '10 mar al 10 dic 2026' 58 354 330 24 13 $C.White $false 1 'Reporting period' | Out-Null
    Add-Rect $cover 50 427 168 61 $C.White 0.08 | Out-Null
    Add-Logo $cover 61 435 146 48 | Out-Null
    Set-SpeakerNotes $cover 'Presenta el periodo completo disponible en la auditoría: del primer evento registrado el 10 de marzo al último dato consultado el 10 de diciembre de 2026.' @('Ilustración editorial generada para la portada. No representa una operación real.', 'El inicio se define por la primera fecha presente en eventos_auditoria; no afirma una fecha oficial de lanzamiento del sistema.')

    # Slide 2: explain the system in everyday language
    $systemSlide = Add-BodySlide $presentation '¿Qué hace Bolipost?' 'Ayuda a organizar un envío desde su registro hasta la entrega y el seguimiento.'
    $workflow = @(
        [pscustomobject]@{ Number='01'; Title='Registrar'; Description='Crear el envío con su código y sus datos básicos.' },
        [pscustomobject]@{ Number='02'; Title='Preparar'; Description='Revisar datos como código, peso y estado del paquete.' },
        [pscustomobject]@{ Number='03'; Title='Despachar'; Description='Organizar el traslado entre oficinas y asignarlo al cartero.' },
        [pscustomobject]@{ Number='04'; Title='Entregar y seguir'; Description='Anotar entrega, intento o devolución y consultar el historial.' }
    )
    $workflowX = @(58, 272, 486, 700)
    $workflowColors = @($C.Red, $C.Blue, $C.Green, $C.Yellow)
    for ($i = 0; $i -lt $workflow.Count; $i++) {
        Add-Rect $systemSlide $workflowX[$i] 168 190 205 $C.Pale | Out-Null
        Add-Rect $systemSlide $workflowX[$i] 168 190 5 $workflowColors[$i] | Out-Null
        Add-Text $systemSlide $workflow[$i].Number ($workflowX[$i] + 16) 190 44 24 13 $workflowColors[$i] $true 1 'Step number' | Out-Null
        Add-Text $systemSlide $workflow[$i].Title ($workflowX[$i] + 16) 222 158 30 16 $C.Navy $true 1 'Step title' | Out-Null
        Add-Text $systemSlide $workflow[$i].Description ($workflowX[$i] + 16) 264 158 78 11.5 $C.Text $false 1 'Step description' | Out-Null
    }
    Add-Text $systemSlide 'Términos: EMS es una clase de envío; un recojo es un pedido para retirar un paquete; CARTERO es el estado de un envío asignado a reparto.' 58 411 840 32 11.5 $C.Muted $false 1 'Exhibit note' | Out-Null
    Add-Footer $systemSlide 2 'Referencia: módulos de Paquetes EMS, Paquetes de contrato y Carteros del sistema.'
    Set-SpeakerNotes $systemSlide 'Explica el recorrido postal en términos simples: se registra el envío, se prepara, se mueve hacia su destino y se registra el resultado de la entrega.' @('Las pantallas del sistema incluyen registro y búsqueda de paquetes, almacén y tránsito EMS, bandeja de Carteros, entrega y eventos de seguimiento.', 'El flujo dibuja funciones disponibles en el sistema; no implica que todos los paquetes pasen por cada paso de la misma manera.')

    # Slide 3: explain the measures before showing rankings
    $measureSlide = Add-BodySlide $presentation '¿Qué significan estos números?' 'La auditoría cuenta actividad del sistema; no cuenta personas ni clics exactos.'
    $measureX = @(58, 352, 646)
    $measureTitles = @('ENTRADA A PANTALLA', 'INVOCACIÓN', 'PERIODO')
    $measureBodies = @(
        'Cada vez que se abre o solicita una pantalla. Si alguien vuelve a entrar, se cuenta otra entrada.',
        'Una búsqueda o acción que ejecuta el sistema. Puede activarse con el botón o con Enter.',
        'Del 10 mar al 10 dic de 2026. Marzo y diciembre son parciales; no hay registros previos al 10 mar.'
    )
    $measureColors = @($C.Red, $C.Blue, $C.Green)
    for ($i = 0; $i -lt 3; $i++) {
        Add-Rect $measureSlide $measureX[$i] 166 256 218 $C.Pale | Out-Null
        Add-Rect $measureSlide $measureX[$i] 166 256 5 $measureColors[$i] | Out-Null
        Add-Text $measureSlide $measureTitles[$i] ($measureX[$i] + 16) 190 224 20 10 $measureColors[$i] $true 1 'Measure title' | Out-Null
        Add-Text $measureSlide $measureBodies[$i] ($measureX[$i] + 16) 226 224 112 12.5 $C.Text $false 1 'Measure description' | Out-Null
    }
    Add-Text $measureSlide 'Por eso el informe habla de entradas e invocaciones, no de usuarios únicos o cantidad de clics.' 58 418 840 32 11.5 $C.Muted $false 1 'Exhibit note' | Out-Null
    Add-Footer $measureSlide 3 'Fuente: registros de auditoría del sistema, 10 mar–10 dic 2026.'
    Set-SpeakerNotes $measureSlide 'Aclara cómo leer las cifras antes de presentar los rankings. Una misma persona puede abrir la misma pantalla muchas veces, y una búsqueda puede activarse de más de una manera.' @('El primer evento de auditoría disponible es del 10 de marzo de 2026.', 'Las búsquedas principales están ligadas tanto al botón como a la tecla Enter.', 'La auditoría no identifica personas únicas ni separa clics del botón.')

    # Slide 2: monthly entries across the full recorded period
    $slide2 = Add-BodySlide $presentation 'Uso registrado desde marzo: 1,10 millones de entradas' 'La auditoría disponible cubre del 10 mar al 10 dic de 2026'
    Add-Text $slide2 'Entradas a pantallas por mes' 58 136 340 20 13 $C.Navy $true 1 'Panel heading' | Out-Null
    Add-Text $slide2 '1.102.612 entradas' 652 136 250 20 11 $C.Muted $false 3 'Exhibit note' | Out-Null
    Add-Text $slide2 'MES' 58 157 90 16 8.5 $C.Muted $true 1 'Column heading' | Out-Null
    Add-Text $slide2 'ENTRADAS' 683 157 90 16 8.5 $C.Muted $true 3 'Column heading' | Out-Null
    $monthlyItems = @(
        [pscustomobject]@{ Label='Marzo*'; Value=5489; CountText='5.489'; Share='' },
        [pscustomobject]@{ Label='Abril'; Value=49683; CountText='49.683'; Share='' },
        [pscustomobject]@{ Label='Mayo'; Value=60365; CountText='60.365'; Share='' },
        [pscustomobject]@{ Label='Junio'; Value=70046; CountText='70.046'; Share='' },
        [pscustomobject]@{ Label='Julio'; Value=148417; CountText='148.417'; Share='' },
        [pscustomobject]@{ Label='Agosto'; Value=159908; CountText='159.908'; Share='' },
        [pscustomobject]@{ Label='Septiembre'; Value=183461; CountText='183.461'; Share='' },
        [pscustomobject]@{ Label='Octubre'; Value=169515; CountText='169.515'; Share='' },
        [pscustomobject]@{ Label='Noviembre'; Value=179291; CountText='179.291'; Share='' },
        [pscustomobject]@{ Label='Diciembre*'; Value=76437; CountText='76.437'; Share='' }
    )
    Add-BarRows $slide2 $monthlyItems 183461 174 28 250 390 683 0 $false $true
    Add-Text $slide2 '* Marzo comienza el día 10; diciembre incluye datos hasta el día 10.' 58 463 770 18 9.5 $C.Muted $false 1 'Exhibit note' | Out-Null
    Add-Footer $slide2 4 'Fuente: auditoría del sistema, entradas a pantallas, 10 mar–10 dic 2026.'
    Set-SpeakerNotes $slide2 'Muestra la actividad mensual desde el primer registro disponible. Marzo y diciembre son parciales: el primer evento es del 10 de marzo y el corte de datos fue el 10 de diciembre de 2026.' @('Conteo de eventos ENTRO en eventos_auditoria, agregado por mes.', 'Total del periodo: 1.102.612 entradas a pantallas.', 'El total excluye otros tipos de auditoría que no son entradas a pantalla.')

    # Slide 3: module usage across the full recorded period
    $slide3 = Add-BodySlide $presentation 'Paquetes de contrato lidera las entradas por área' 'Las áreas agrupan pantallas que apoyan distintos trabajos postales.'
    Add-Text $slide3 'Entradas registradas por área' 58 136 320 20 13 $C.Navy $true 1 'Panel heading' | Out-Null
    Add-Text $slide3 '1.102.612 entradas a pantallas' 652 136 250 20 11 $C.Muted $false 3 'Exhibit note' | Out-Null
    Add-Text $slide3 'ENTRADAS' 678 157 76 16 8.5 $C.Muted $true 3 'Column heading' | Out-Null
    Add-Text $slide3 'DEL TOTAL' 771 157 75 16 8.5 $C.Muted $true 3 'Column heading' | Out-Null
    $moduleItems = @(
        [pscustomobject]@{ Label='Paquetes de contrato'; Value=306011; CountText='306.011'; Share='27,8%' },
        [pscustomobject]@{ Label='Carteros'; Value=292765; CountText='292.765'; Share='26,6%' },
        [pscustomobject]@{ Label='Otras pantallas'; Value=203696; CountText='203.696'; Share='18,5%' },
        [pscustomobject]@{ Label='Paquetes EMS'; Value=122283; CountText='122.283'; Share='11,1%' },
        [pscustomobject]@{ Label='Inicio y tablero'; Value=101864; CountText='101.864'; Share='9,2%' },
        [pscustomobject]@{ Label='Eventos'; Value=47885; CountText='47.885'; Share='4,3%' },
        [pscustomobject]@{ Label='Facturación'; Value=16247; CountText='16.247'; Share='1,5%' },
        [pscustomobject]@{ Label='Alertas de empresa'; Value=11861; CountText='11.861'; Share='1,1%' }
    )
    Add-BarRows $slide3 $moduleItems 306011 177 36 258 400 676 771 $true $true
    Add-Text $slide3 'Contrato agrupa envíos bajo convenio; Carteros incluye la bandeja de reparto y las pantallas de entrega.' 58 463 770 18 9.5 $C.Muted $false 1 'Exhibit note' | Out-Null
    Add-Footer $slide3 5 'Fuente: auditoría del sistema, entradas agregadas por área, 10 mar–10 dic 2026.'
    Set-SpeakerNotes $slide3 'Paquetes de contrato agrupa pantallas para envíos bajo contrato; Carteros cubre la bandeja de paquetes y la entrega.' @('Consulta agregada de eventos_auditoria, unida con auditoria por auditoria_id.', 'Los grupos se derivan del nombre de la ruta. Otras pantallas reúne rutas que no tienen uno de los prefijos destacados.', 'Periodo disponible: primer evento el 10 de marzo y corte el 10 de diciembre de 2026.')

    # Slide 6: department activity, classified from each user's assigned regional
    $departmentSlide = Add-BodySlide $presentation 'Entre usuarios sin empresa, La Paz lidera' '267.250 entradas a pantallas, registradas por 56 cuentas activas.'
    Add-Text $departmentSlide 'Entradas según la Regional asignada al usuario' 58 136 440 20 13 $C.Navy $true 1 'Panel heading' | Out-Null
    Add-Text $departmentSlide '714.069 entradas clasificadas' 620 136 282 20 10.5 $C.Muted $false 3 'Exhibit note' | Out-Null
    Add-Text $departmentSlide 'DEPARTAMENTO' 58 158 150 16 8.5 $C.Muted $true 1 'Column heading' | Out-Null
    Add-Text $departmentSlide 'ENTRADAS' 586 158 90 16 8.5 $C.Muted $true 3 'Column heading' | Out-Null
    Add-Text $departmentSlide 'CUENTAS ACTIVAS' 712 158 150 16 8.5 $C.Muted $true 3 'Column heading' | Out-Null
    $departmentItems = @(
        [pscustomobject]@{ Label='La Paz'; Value=267250; CountText='267.250'; Accounts='56' },
        [pscustomobject]@{ Label='Santa Cruz'; Value=136817; CountText='136.817'; Accounts='22' },
        [pscustomobject]@{ Label='Cochabamba'; Value=92707; CountText='92.707'; Accounts='11' },
        [pscustomobject]@{ Label='Chuquisaca'; Value=54080; CountText='54.080'; Accounts='6' },
        [pscustomobject]@{ Label='Tarija'; Value=41740; CountText='41.740'; Accounts='4' },
        [pscustomobject]@{ Label='Oruro'; Value=41167; CountText='41.167'; Accounts='3' },
        [pscustomobject]@{ Label='Potosí'; Value=32079; CountText='32.079'; Accounts='3' },
        [pscustomobject]@{ Label='Beni'; Value=28482; CountText='28.482'; Accounts='3' },
        [pscustomobject]@{ Label='Pando'; Value=19747; CountText='19.747'; Accounts='2' }
    )
    for ($i = 0; $i -lt $departmentItems.Count; $i++) {
        $item = $departmentItems[$i]
        $rowY = 180 + ($i * 30)
        Add-Text $departmentSlide $item.Label 58 ($rowY - 3) 145 22 11.5 $C.Text ($i -eq 0) 1 'Department label' | Out-Null
        Add-Rect $departmentSlide 215 ($rowY + 2) 360 13 $C.Track | Out-Null
        $scaledWidth = [Math]::Max(5, [Math]::Round(360 * ($item.Value / 267250), 0))
        $barColor = if ($i -eq 0) { $C.Red } else { $C.Blue }
        Add-Rect $departmentSlide 215 ($rowY + 2) $scaledWidth 13 $barColor | Out-Null
        Add-Text $departmentSlide $item.CountText 586 ($rowY - 3) 90 22 11 $C.Text $true 3 'Department entries' | Out-Null
        Add-Text $departmentSlide $item.Accounts 748 ($rowY - 3) 74 22 11 $C.Text $false 3 'Active accounts' | Out-Null
    }
    Add-Text $departmentSlide 'Solo cuentas sin empresa asociada. Regional → departamento: Sucre→Chuquisaca, Trinidad→Beni, Cobija→Pando. Se excluyen 21 entradas de 2 cuentas sin Regional. Cuenta activa = cuenta con al menos una entrada.' 58 454 840 29 8.5 $C.Muted $false 1 'Method note' | Out-Null
    Add-Footer $departmentSlide 6 'Fuente: auditoría, usuarios sin empresa, Regional y departamento asignado, 10 mar–10 dic 2026.'
    Set-SpeakerNotes $departmentSlide 'La Paz registra más entradas entre usuarios sin empresa asociada.' @('Se incluyeron eventos ENTRO de cuentas cuyo perfil no tiene una empresa asociada (empresa_id vacío).', 'La interfaz llama Regional a ese campo; se asignó la ciudad sede al departamento correspondiente: Sucre a Chuquisaca, Trinidad a Beni y Cobija a Pando. Potosi con y sin tilde se normalizó.', 'Cuentas activas son IDs de usuario distintos sin empresa con al menos una entrada en el periodo. Se excluyeron 21 entradas de 2 cuentas sin Regional.', 'La diapositiva final se conserva con los totales generales del sistema, incluyendo cuentas con empresa.')

    # Slide 4: top screens across the full recorded period
    $slide4 = Add-BodySlide $presentation 'La pantalla más visitada es la bandeja CARTERO' 'Es la bandeja personal para gestionar paquetes que van a entrega o a provincia.'
    Add-Text $slide4 'Pantallas con más entradas' 58 139 340 20 13 $C.Navy $true 1 'Panel heading' | Out-Null
    Add-Text $slide4 'ENTRADAS' 691 162 77 16 8.5 $C.Muted $true 3 'Column heading' | Out-Null
    Add-Text $slide4 'DEL TOTAL' 784 162 69 16 8.5 $C.Muted $true 3 'Column heading' | Out-Null
    $pageItems = @(
        [pscustomobject]@{ Label='Bandeja CARTERO'; Value=139573; CountText='139.573'; Share='12,7%' },
        [pscustomobject]@{ Label='Paquetes contrato, listado'; Value=119624; CountText='119.624'; Share='10,8%' },
        [pscustomobject]@{ Label='Carteros, entrega'; Value=111425; CountText='111.425'; Share='10,1%' },
        [pscustomobject]@{ Label='Paquetes contrato, reporte'; Value=79305; CountText='79.305'; Share='7,2%' },
        [pscustomobject]@{ Label='Paquetes contrato, registro'; Value=77999; CountText='77.999'; Share='7,1%' },
        [pscustomobject]@{ Label='Tablero principal'; Value=50291; CountText='50.291'; Share='4,6%' }
    )
    Add-BarRows $slide4 $pageItems 139573 182 46 285 390 692 784 $true $true
    Add-Text $slide4 'La bandeja muestra paquetes en estado CARTERO; un paquete puede aparecer en varias visitas.' 58 463 770 18 9.5 $C.Muted $false 1 'Exhibit note' | Out-Null
    Add-Footer $slide4 7 'Fuente: auditoría del sistema, entradas agregadas por pantalla, 10 mar–10 dic 2026.'
    Set-SpeakerNotes $slide4 'La bandeja CARTERO es la pantalla individual con más entradas. En ella el personal gestiona paquetes asignados para entrega o envío a provincia.' @('La vista la describe como bandeja personal para gestionar entregas y envíos a provincia.', 'El conteo registra solicitudes de pantalla, no carteros o usuarios únicos.', 'Los porcentajes usan 1.102.612 entradas a pantallas como denominador.')

    # Slide 7: explain the most frequently invoked functions
    $slide5 = Add-BodySlide $presentation 'Las búsquedas son las funciones más repetidas' 'Buscar paquetes EMS encabeza las invocaciones registradas.'
    Add-Text $slide5 'Función' 58 162 240 16 8.5 $C.Muted $true 1 'Column heading' | Out-Null
    Add-Text $slide5 'INVOCACIONES' 714 162 111 16 8.5 $C.Muted $true 3 'Column heading' | Out-Null
    $actionItems = @(
        [pscustomobject]@{ Label='Buscar paquetes EMS'; Description='Encuentra envíos EMS por código o datos de la tabla.'; Value=131589; CountText='131.589' },
        [pscustomobject]@{ Label='Filtrar registros en Eventos'; Description='Busca movimientos por código, evento, usuario o fecha.'; Value=120965; CountText='120.965' },
        [pscustomobject]@{ Label='Buscar recojos'; Description='Busca por código un pedido para recoger un envío.'; Value=76466; CountText='76.466' }
    )
    for ($i = 0; $i -lt $actionItems.Count; $i++) {
        $item = $actionItems[$i]
        $rowY = 190 + ($i * 78)
        Add-Text $slide5 $item.Label 58 ($rowY - 5) 245 18 12.5 $C.Text ($i -eq 0) 1 'Function label' | Out-Null
        Add-Text $slide5 $item.Description 58 ($rowY + 15) 245 30 9.5 $C.Muted $false 1 'Function description' | Out-Null
        Add-Rect $slide5 314 ($rowY + 5) 386 15 $C.Track | Out-Null
        $scaledWidth = [Math]::Max(5, [Math]::Round(386 * ($item.Value / 131589), 0))
        $barColor = if ($i -eq 0) { $C.Red } else { $C.Blue }
        Add-Rect $slide5 314 ($rowY + 5) $scaledWidth 15 $barColor | Out-Null
        Add-Text $slide5 $item.CountText 725 ($rowY + 1) 78 24 12.5 $C.Text $true 3 'Function value' | Out-Null
    }
    Add-Text $slide5 'El botón Buscar y la tecla Enter ejecutan la misma función; no se mide el clic exacto.' 58 438 840 20 9.5 $C.Muted $false 1 'Exhibit note' | Out-Null
    Add-Footer $slide5 8 'Fuente: auditoría del sistema, invocaciones de funciones, 10 mar–10 dic 2026.'
    Set-SpeakerNotes $slide5 'Explica cada función en lenguaje cotidiano y presenta el conteo como invocaciones.' @('Buscar paquetes EMS localiza envíos en las tablas EMS.', 'Filtrar registros en Eventos permite acotar el historial de movimientos por datos del paquete, evento, usuario o fecha.', 'Buscar recojos localiza una solicitud por código para continuar el proceso de recojo y almacén.', 'La auditoría registra la llamada del método, sin distinguir el botón Buscar de Enter.')

    # Ranked accounts by recorded screen entries
    $userSlide = Add-BodySlide $presentation 'Ranking de cuentas por entradas a pantallas' 'Las seis cuentas con más entradas registradas, entre el 10 mar y el 10 dic de 2026.'
    Add-Text $userSlide 'PUESTO' 58 143 54 16 8.5 $C.Muted $true 1 'Column heading' | Out-Null
    Add-Text $userSlide 'CUENTA · REGIONAL' 106 143 230 16 8.5 $C.Muted $true 1 'Column heading' | Out-Null
    Add-Text $userSlide 'ENTRADAS' 722 143 80 16 8.5 $C.Muted $true 3 'Column heading' | Out-Null
    $userItems = @(
        [pscustomobject]@{ Rank='1.º'; Label='SANCHEZ SANTILLAN OSCAR · Sucre'; Value=28020; CountText='28.020' },
        [pscustomobject]@{ Rank='2.º'; Label='SINCA CONDORI BRYAN SERGIO · La Paz'; Value=19530; CountText='19.530' },
        [pscustomobject]@{ Rank='2.º'; Label='GUNNAR LARRAZABAL FLORES · Potosí'; Value=19530; CountText='19.530' },
        [pscustomobject]@{ Rank='4.º'; Label='GUZMAN ESCOBAR SEVERO · Cochabamba'; Value=19302; CountText='19.302' },
        [pscustomobject]@{ Rank='5.º'; Label='Wilson Cóndori Santos · Oruro'; Value=17977; CountText='17.977' },
        [pscustomobject]@{ Rank='6.º'; Label='Saúl Eduardo Seoane iraizos · La Paz'; Value=17858; CountText='17.858' }
    )
    for ($i = 0; $i -lt $userItems.Count; $i++) {
        $item = $userItems[$i]
        $rowY = 170 + ($i * 43)
        Add-Text $userSlide $item.Rank 58 ($rowY - 3) 42 22 11 $C.Muted ($i -eq 0) 1 'User rank' | Out-Null
        Add-Text $userSlide $item.Label 106 ($rowY - 3) 200 22 10.2 $C.Text ($i -eq 0) 1 'User label' | Out-Null
        Add-Rect $userSlide 314 ($rowY + 2) 380 14 $C.Track | Out-Null
        $scaledWidth = [Math]::Max(5, [Math]::Round(380 * ($item.Value / 28020), 0))
        $barColor = if ($i -eq 0) { $C.Red } else { $C.Blue }
        Add-Rect $userSlide 314 ($rowY + 2) $scaledWidth 14 $barColor | Out-Null
        Add-Text $userSlide $item.CountText 712 ($rowY - 3) 90 22 11 $C.Text $true 3 'User entries' | Out-Null
    }
    Add-Text $userSlide 'Todas las cuentas están incluidas. El puesto 2.º está empatado. Cada registro es una entrada a pantalla; no equivale a una persona única ni a un clic exacto.' 58 447 840 30 9.5 $C.Muted $false 1 'Method note' | Out-Null
    Add-Footer $userSlide 9 'Fuente: auditoría del sistema, eventos ENTRO agrupados por cuenta y regional, 10 mar–10 dic 2026.'
    Set-SpeakerNotes $userSlide 'Muestra el ranking de las cuentas con más entradas a pantallas en el periodo y explica el empate del segundo puesto.' @('Conteo de eventos ENTRO por usuario_id, del 10 de marzo de 2026 a las 22:04:52 al 10 de diciembre de 2026 a las 12:09:54.', 'SANCHEZ SANTILLAN OSCAR encabeza el ranking con 28.020 entradas; su regional asignada es Sucre.', 'SINCA CONDORI BRYAN SERGIO y GUNNAR LARRAZABAL FLORES comparten el segundo puesto con 19.530 entradas.', 'El ranking incluye todas las cuentas, con y sin empresa asociada. La regional corresponde al campo ciudad del perfil.', 'Cada registro ENTRO representa una entrada a pantalla. Una cuenta puede generar muchas entradas, por lo que el conteo no representa personas únicas ni clics exactos.')

    # Closing slide: five key indicators and measurement limits
    $slide6 = Add-BodySlide $presentation 'Cinco ideas para cerrar' 'Qué muestran los registros disponibles'
    $colX = @(58, 229, 400, 571, 742)
    $colColors = @($C.Red, $C.Blue, $C.Green, $C.Navy, $C.Blue)
    $bigValues = @('306.011', '139.573', '131.589', '267.250', '28.020')
    $bigLabels = @('Paquetes de contrato', 'Bandeja CARTERO', 'Buscar paquetes EMS', 'La Paz, sin empresa', 'SANCHEZ SANTILLAN OSCAR')
    $bigSubtitles = @('Área con más actividad, 27,8%', 'Pantalla más visitada', 'Función más invocada', 'Más entradas; 56 cuentas activas', 'Más entradas a pantallas; regional Sucre')
    for ($i = 0; $i -lt 5; $i++) {
        Add-Rect $slide6 $colX[$i] 162 160 4 $colColors[$i] | Out-Null
        Add-Text $slide6 $bigValues[$i] $colX[$i] 184 160 39 26 $colColors[$i] $true 1 'Key metric' | Out-Null
        $labelFont = if ($i -eq 4) { 10.5 } else { 12 }
        Add-Text $slide6 $bigLabels[$i] $colX[$i] 233 160 48 $labelFont $C.Text $true 1 'Panel heading' | Out-Null
        Add-Text $slide6 $bigSubtitles[$i] $colX[$i] 291 160 54 9.5 $C.Muted $false 1 'Text' | Out-Null
    }
    Add-Rect $slide6 58 357 844 1 $C.Rule | Out-Null
    Add-Text $slide6 'Idea central' 58 377 220 23 15 $C.Navy $true 1 'Panel heading' | Out-Null
    Add-Text $slide6 'Paquetes de contrato lidera por actividad; CARTERO, por visitas; y Buscar paquetes EMS, por invocaciones. Entre usuarios sin empresa, La Paz registra más entradas. La cuenta SANCHEZ SANTILLAN OSCAR encabeza las entradas a pantallas con 28.020. Son registros, no personas únicas ni clics exactos.' 58 405 838 70 11.5 $C.Text $false 1 'Text' | Out-Null
    Add-Footer $slide6 10 'Fuente: auditoría del sistema, agregados de pantallas y funciones, 10 mar–10 dic 2026.'
    Set-SpeakerNotes $slide6 'Cierra con las cinco cifras principales; el departamento cuenta solo usuarios sin empresa asociada, y el usuario con mayor uso se calcula entre todas las cuentas.' @('Paquetes de contrato es el área con más actividad general: 306.011 entradas.', 'La bandeja CARTERO es la pantalla más visitada y buscar paquetes EMS es la función más invocada.', 'La Paz registra 267.250 entradas entre cuentas sin empresa asociada, de 56 cuentas activas.', 'SANCHEZ SANTILLAN OSCAR encabeza las entradas a pantallas entre todas las cuentas, con 28.020 registros; su regional registrada es Sucre.', 'El ranking de usuarios cuenta eventos ENTRO (entradas a pantallas) entre 10 mar y 10 dic de 2026. No equivale a personas únicas ni a clics exactos.')

    $presentation.SaveAs($finalPath, 24)
    for ($i = 1; $i -le $presentation.Slides.Count; $i++) {
        $pngPath = Join-Path $renderDir ('slide-{0:D2}.png' -f $i)
        $presentation.Slides.Item($i).Export($pngPath, 'PNG', 1600, 900)
    }
    $presentation.Close()
    $powerPoint.Quit()
    Write-Output ('Created: ' + $finalPath)
    Write-Output ('Slides: 10')
    Write-Output ('Renders: ' + $renderDir)
}
finally {
    if ($presentation) { try { [System.Runtime.InteropServices.Marshal]::ReleaseComObject($presentation) | Out-Null } catch { } }
    if ($powerPoint) { try { [System.Runtime.InteropServices.Marshal]::ReleaseComObject($powerPoint) | Out-Null } catch { } }
    [GC]::Collect()
    [GC]::WaitForPendingFinalizers()
}
