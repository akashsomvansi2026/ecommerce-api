param([string] $MySqlServer = 'C:\Program Files\MySQL\MySQL Server 26.10\bin\mysqld.exe')

$ErrorActionPreference = 'Stop'
$qa = Join-Path ([System.IO.Path]::GetTempPath()) ('portfolio-http-' + [guid]::NewGuid())
New-Item -ItemType Directory -Path $qa | Out-Null
$env:PORTFOLIO_QA_DIR = $qa
function Get-LoopbackPort {
    $listener = [System.Net.Sockets.TcpListener]::new([System.Net.IPAddress]::Loopback, 0)
    $listener.Start()
    try { return $listener.LocalEndpoint.Port } finally { $listener.Stop() }
}
$dbPort = Get-LoopbackPort
$httpPort = Get-LoopbackPort
while ($httpPort -eq $dbPort) { $httpPort = Get-LoopbackPort }
$apiBase = "http://127.0.0.1:$httpPort"
$mysql = (Resolve-Path -LiteralPath $MySqlServer).Path
$data = Join-Path $qa 'data'
$log = Join-Path $qa 'mysql.log'
$arguments = @('--no-defaults',('--datadir="{0}"' -f $data),('--log-error="{0}"' -f $log))
$init = Start-Process -FilePath $mysql -ArgumentList ($arguments + '--initialize-insecure') -WindowStyle Hidden -Wait -PassThru
if ($init.ExitCode -ne 0) { Get-Content $log; exit 1 }
$db = Start-Process -FilePath $mysql -ArgumentList ($arguments + @("--port=$dbPort",'--bind-address=127.0.0.1','--mysqlx=OFF','--skip-log-bin')) -WindowStyle Hidden -PassThru
$web = $null
$realtime = $null
try {
    for ($attempt=0; $attempt -lt 30; $attempt++) {
        if ($db.HasExited) { Get-Content $log; exit 1 }
        if (Select-String -Path $log -Pattern 'ready for connections' -Quiet) { break }
        Start-Sleep -Seconds 1
    }
    $env:DB_HOST = '127.0.0.1'
    $env:DB_DATABASE = 'akash_portfolio'
    $env:DB_PORT = [string] $dbPort
    $env:DB_USERNAME = 'portfolio_qa'
    $env:DB_PASSWORD = [guid]::NewGuid().ToString('N')
    $env:PORTFOLIO_JWT_KEY = [guid]::NewGuid().ToString('N') + [guid]::NewGuid().ToString('N')
    $env:RAZORPAY_KEY_SECRET = [guid]::NewGuid().ToString('N')
    $env:PORTFOLIO_UPLOAD_ROOT = Join-Path $qa 'uploads'
    Write-Output "Test directory: $qa"
    $fixture = Join-Path $qa 'setup.php'
    Set-Content -LiteralPath $fixture -Encoding utf8 -Value @'
<?php
$db = new PDO(('mysql:host=127.0.0.1;port=' . getenv('DB_PORT')), 'root', '');
$db->exec('CREATE DATABASE akash_portfolio CHARACTER SET utf8mb4');
$db->exec('USE akash_portfolio');
foreach (['database/migrations/001_portfolio.sql', 'database/migrations/002_realtime.sql'] as $file) {
    $db->exec(file_get_contents($file));
}
$login = "'portfolio_qa'@'localhost'";
$db->exec("CREATE USER $login IDENTIFIED BY " . $db->quote(getenv('DB_PASSWORD')));
$db->exec("GRANT SELECT, INSERT, UPDATE, DELETE ON akash_portfolio.* TO $login");
$password = password_hash('PortfolioQA123', PASSWORD_BCRYPT);
$hash = '$2a$' . substr($password, 4);
if (!password_verify('PortfolioQA123', $hash)) throw new RuntimeException('BCrypt compatibility failed');
$db->prepare("INSERT INTO portfolio_Users (FullName, Email, PasswordHash, Role, CreatedAt) VALUES ('QA Admin','admin@example.test',?,'Admin',UTC_TIMESTAMP())")->execute([$hash]);
file_put_contents(getenv('PORTFOLIO_QA_DIR') . '/sample.pdf', "%PDF-1.4\n1 0 obj\n<< /Type /Catalog >>\nendobj\n%%EOF\n");
'@
    php $fixture
    if ($LASTEXITCODE) { exit $LASTEXITCODE }
    $stdout = Join-Path $qa 'php-out.log'
    $stderr = Join-Path $qa 'php-err.log'
    $web = Start-Process -FilePath (Get-Command php).Source -ArgumentList @('-d','variables_order=EGPCS','-d',('error_log="{0}"' -f (Join-Path $qa 'app.log')),'-S',"127.0.0.1:$httpPort",'-t','public','public/index.php') -WindowStyle Hidden -PassThru -RedirectStandardOutput $stdout -RedirectStandardError $stderr
    Start-Sleep -Milliseconds 900
    function Check($condition, $label) {
        if (!$condition) { throw "Failed $label" }
        Write-Output "PASS $label"
    }
    function Request($method, $path, $token, $body, $expected = 200) {
        $headers = @{}
        if ($token) { $headers.Authorization = "Bearer $token" }
        $params = @{ Method = $method; Uri = "$apiBase$path"; Headers = $headers; SkipHttpErrorCheck = $true }
        if ($null -ne $body) { $params.ContentType = 'application/json'; $params.Body = ConvertTo-Json -InputObject $body -Depth 15 }
        $response = Invoke-WebRequest @params
        if ($response.StatusCode -ne $expected) { throw "$method $path returned $($response.StatusCode): $($response.Content)" }
        if ($response.Headers['Content-Type'] -like '*json*') { return $response.Content | ConvertFrom-Json -Depth 20 }
        return $response
    }
    Check ((Request GET '/api/health' $null $null).status -eq 'healthy') 'portfolio health'
    $admin = (Request POST '/api/auth/login' $null @{email='admin@example.test'; password='PortfolioQA123'}).data
    Check ($admin.user.role -eq 'Admin') 'source-format BCrypt login'
    $user = (Request POST '/api/auth/register' $null @{email='viewer@example.test';fullName='Viewer';password='ViewerQA123'; confirmPassword='ViewerQA123'}).data
    Check ($user.user.role -eq 'User') 'public registration issues User token'
    $rotated = (Request POST '/api/auth/refresh' $null @{refreshToken=$user.refreshToken}).data
    $null = Request POST '/api/auth/refresh' $null @{refreshToken=$user.refreshToken} 401
    Check ($rotated.refreshToken -ne $user.refreshToken) 'refresh rotation and replay rejection'
    Check ((Request GET '/api/auth/me' $rotated.accessToken $null).data.user.email -eq 'viewer@example.test') 'JWT authentication'
    $null = Request POST '/api/auth/change-password' $rotated.accessToken @{currentPassword='ViewerQA123';newPassword='ViewerUpdated123'}
    $null = Request POST '/api/auth/logout' $null @{refreshToken=$rotated.refreshToken}
    $null = Request POST '/api/auth/refresh' $null @{refreshToken=$rotated.refreshToken} 401
    Check $true 'change password and revoke refresh token'
    $skill = @{name='PHP';category='Backend';proficiencyLevel=80;sortOrder=1}
    $null = Request POST '/api/skills' $user.accessToken $skill 403
    $created = (Request POST '/api/skills' $admin.accessToken $skill).data
    Check ((Request GET '/api/skills?category=Backend' $null $null).data[0].name -eq 'PHP') 'admin CRUD with public filter'
    $skill.name = 'PHP and MySQL'
    Check ((Request PUT "/api/skills/$($created.id)" $admin.accessToken $skill).data.name -eq $skill.name) 'update skill'
    $null = Request DELETE "/api/skills/$($created.id)" $admin.accessToken $null
    $null = Request PUT "/api/skills/$($created.id)" $admin.accessToken $skill 404
    $project = @{title='Migration';description='PDO implementation';startDate='2026-01-01T00:00:00Z'; technologies=@('PHP','MySQL')}
    $id = (Request POST '/api/projects' $admin.accessToken $project).data.id
    Check ((Request GET "/api/projects/$id" $null $null).data.technologies.Count -eq 2) 'project technologies round-trip'
    Check ((Request GET '/api/projects?technology=MySQL' $null $null).data.Count -eq 1) 'project technology search'
    $null = Request PUT '/api/profile' $admin.accessToken @{fullName='Portfolio Owner';title='Developer';email='owner@example.test';profileImageUrl='/uploads/portrait.png'}
    Check ((Request GET '/api/profile' $null $null).data.fullName -eq 'Portfolio Owner') 'public portfolio profile'
    $contactId = (Request POST '/api/contact' $null @{name='Visitor';email='visitor@example.test';message='Hello'}).data.id
    $null = Request PUT "/api/contact/$contactId/read" $admin.accessToken $null
    Check ((Request GET '/api/contact?isRead=true' $admin.accessToken $null).data[0].id -eq $contactId) 'contact and mark-as-read'
    Check ((Request GET '/api/dashboard' $admin.accessToken $null).data.projectCount -eq 1) 'admin dashboard'
    $upload = Invoke-RestMethod -Uri "$apiBase/api/resume/upload" -Method POST -Headers @{Authorization="Bearer $($admin.accessToken)"} -Form @{file=Get-Item (Join-Path $qa 'sample.pdf')}
    Check ($upload.success -and $upload.fileId -ge 1) 'multipart PDF resume upload'
    Check ((Request GET '/api/resume/info' $null $null).url -eq $upload.url) 'uploaded resume becomes active'
    $public = Request GET $upload.url $null $null
    Check ($public.Headers['Content-Type'] -like 'application/pdf*') 'public file download'
    $download = Request GET "/api/files-api/download/$($upload.fileId)" $admin.accessToken $null
    Check ($download.RawContentLength -eq $public.RawContentLength) 'authorized file download'
    $null = Request DELETE "/api/files-api/$($upload.fileId)" $admin.accessToken $null
    $null = Request GET $upload.url $null $null 404
    $null = Request DELETE "/api/files-api/permanent/$($upload.fileId)" $admin.accessToken $null
    Check $true 'soft and permanent file deletion'
    $settings = Request GET '/api/site-settings' $null $null
    Check ($settings.data.siteTitle -eq 'Akash Singh') 'site settings defaults'
    $saved = Request PUT '/api/site-settings' $admin.accessToken @{siteTitle='Portfolio QA'}
    Check (($saved.data.siteTitle -eq 'Portfolio QA') -and ($saved.data.particleOpacity -eq 0.3)) 'site settings persistence and decimal output'
    $class = (Request POST '/api/online-classes' $admin.accessToken @{title='PHP 101';isPublished=$true;slides=@(@{type='cover';title='Introduction'})}).data
    Check ((Request GET "/api/online-classes/public/$($class.slug)" $null $null).data.slideCount -eq 1) 'published online class'
    $copy = (Request POST "/api/online-classes/$($class.id)/duplicate" $admin.accessToken $null).data
    $null = Request GET "/api/online-classes/public/$($copy.slug)" $null $null 404
    Check (((Request GET '/api/online-classes?status=draft&pageSize=1' $admin.accessToken $null).total -eq 1) -and !$copy.isPublished) 'draft duplication and pagination'
    $null = Request POST '/api/vocabulary/seed' $admin.accessToken $null
    $vocabulary = Request GET '/api/vocabulary?pageSize=2&category=Greetings' $null $null
    Check (($vocabulary.total -gt 100) -and ($vocabulary.data.Count -eq 2)) 'vocabulary seeding and pagination'
    $null = Request POST '/api/vocabulary/seed' $admin.accessToken $null
    Check ((Request GET '/api/vocabulary?pageSize=2&category=Greetings' $null $null).total -eq $vocabulary.total) 'idempotent seeding'
    $bulk = Request POST '/api/vocabulary/bulk' $admin.accessToken @{words=@(@{englishWord='Test-specific term';difficultyLevel=3},@{englishWord='Test-specific term';difficultyLevel=3});defaultCategory='QA'}
    Check (($bulk.data.insertedCount -eq 1) -and ($bulk.data.skippedCount -eq 1)) 'vocabulary bulk duplicate handling'
    Check ((Request GET '/api/registration/stats' $admin.accessToken $null).data.totalRegistrations -eq 0) 'registration stats access'
    $null = Request POST '/api/create-order' $null @{amount=10;currency='INR'} 400
    Check $true 'order pricing validation'
    $payload = [Text.Encoding]::UTF8.GetBytes('order_QA1|pay_QA1')
    $hmac = [System.Security.Cryptography.HMACSHA256]::new([Text.Encoding]::UTF8.GetBytes($env:RAZORPAY_KEY_SECRET))
    $hex = [Convert]::ToHexString($hmac.ComputeHash($payload)).ToLowerInvariant()
    $verification = Request POST '/api/verify-payment' $null @{razorpayOrderId='order_QA1';razorpayPaymentId='pay_QA1';razorpaySignature=$hex}
    Check $verification.data.verified 'Razorpay signature validation'
    $null = Request POST '/api/verify-payment' $null @{razorpayOrderId='order_QA1';razorpayPaymentId='pay_QA2';razorpaySignature=$hex} 400
    $env:PORTFOLIO_REALTIME_PORT = [string] (Get-LoopbackPort)
    $realtimeError = Join-Path $qa 'ws-error.log'
    $realtime = Start-Process -FilePath (Get-Command php).Source -ArgumentList @('bin/realtime.php') -WindowStyle Hidden -PassThru -RedirectStandardError $realtimeError
    Start-Sleep -Milliseconds 600
    function Read-WebSocket($socket, $timeout = 4000) {
        $buffer = New-Object byte[] 8192
        $cancel = [System.Threading.CancellationTokenSource]::new($timeout)
        try {
            $frame = $socket.ReceiveAsync([ArraySegment[byte]]::new($buffer), $cancel.Token).GetAwaiter().GetResult()
            return [Text.Encoding]::UTF8.GetString($buffer, 0, $frame.Count) | ConvertFrom-Json -Depth 20
        } finally {
            $cancel.Dispose()
        }
    }
    function Open-WebSocket($token) {
        $client = [System.Net.WebSockets.ClientWebSocket]::new()
        $client.Options.AddSubProtocol('json')
        $url = "ws://127.0.0.1:$($env:PORTFOLIO_REALTIME_PORT)/api/realtime?token=$token"
        $cancel = [System.Threading.CancellationTokenSource]::new(4000)
        try {
            $null = $client.ConnectAsync([Uri] $url, $cancel.Token).GetAwaiter().GetResult()
        } finally {
            $cancel.Dispose()
        }
        return $client
    }
    $socket = Open-WebSocket $user.accessToken
    Check ((Read-WebSocket $socket).type -eq 'presence') 'authenticated websocket presence'
    $rejected = $false
    try {
        $invalid = Open-WebSocket 'invalid-token'
        $invalid.Dispose()
    } catch {
        $rejected = $_.Exception.ToString() -match '401'
    }
    Check $rejected 'invalid websocket token gets HTTP 401'
    $pairing = (Request POST '/api/children/pair-code' $user.accessToken @{expiresInSeconds=300}).data
    $child = (Request POST '/api/children/pair' $user.accessToken @{code=$pairing.code;name='Test profile'}).data.child
    $null = Request POST '/api/children/pair' $user.accessToken @{code=$pairing.code;name='Replay'} 400
    Check ($child.isTrackingEnabled -and $pairing.qrPayload -like 'childtracker:pair:*') 'pairing requires single-use expiring code'
    $null = Request GET "/api/children/$($child.id)" $admin.accessToken $null 404
    $null = Request POST "/api/sos/$($child.id)/trigger" $admin.accessToken @{location=@{lat=1;lng=2}} 404
    Check $true 'child and SOS ownership isolation'
    $fence = (Request POST '/api/geofences' $user.accessToken @{name='Home';center=@{lat=1;lng=2};childIds=@($child.id)}).data.geofence
    Check (($fence.childIds[0] -eq $child.id) -and $fence.enabled) 'geofence location and owned association'
    $null = Request PATCH "/api/geofences/$($fence.id)" $user.accessToken @{enabled=$false}
    $subscription = [Text.Encoding]::UTF8.GetBytes((@{action='subscribe';childIds=@([string] $child.id)} | ConvertTo-Json -Compress))
    $null = $socket.SendAsync([ArraySegment[byte]]::new($subscription), [System.Net.WebSockets.WebSocketMessageType]::Text, $true, [Threading.CancellationToken]::None).GetAwaiter().GetResult()
    Start-Sleep -Milliseconds 400
    $event = (Request POST "/api/sos/$($child.id)/trigger" $user.accessToken @{location=@{lat=1;lng=2}}).data.event
    $socketEvent = Read-WebSocket $socket
    Check (($socketEvent.type -eq 'sos') -and ($socketEvent.data.id -eq $event.id)) 'websocket SOS delivery after owned subscription'
    $socket.Dispose()
    $updated = (Request PATCH "/api/sos/$($event.id)/status" $user.accessToken @{status='acknowledged'}).data.event
    Check (($updated.status -eq 'acknowledged') -and ($null -ne $updated.acknowledgedAt)) 'SOS state transition'
    $notifications = (Request GET '/api/notifications' $user.accessToken $null).data
    Check (($notifications.total -eq 1) -and ($notifications.items[0].category -eq 'sos')) 'SOS notification created'
    $null = Request POST "/api/notifications/$($notifications.items[0].id)/read" $user.accessToken $null
    Check ((Request GET '/api/notifications' $user.accessToken $null).data.items[0].isRead) 'notification acknowledgement'
    $null = Request PATCH "/api/geofences/$($fence.id)" $user.accessToken @{enabled=$true}
    $env:PORTFOLIO_QA_OWNER = [string] $user.user.id
    $env:PORTFOLIO_QA_CHILD = [string] $child.id
    php -r 'require "config/bootstrap.php"; $repository = new App\Repositories\PortfolioRepository(Config\Database::connect()); $family = new App\Services\FamilyService($repository, (int) getenv("PORTFOLIO_QA_OWNER")); $child = (int) getenv("PORTFOLIO_QA_CHILD"); $family->ingestLocation($child, ["lat"=>1,"lng"=>2,"deviceId"=>"qa-device"]); $family->ingestLocation($child, ["lat"=>1.01,"lng"=>2,"deviceId"=>"qa-device"]);'
    if ($LASTEXITCODE) { exit $LASTEXITCODE }
    $history = (Request GET "/api/children/$($child.id)/location/history" $user.accessToken $null).data
    Check (($history.points.Count -eq 2) -and ($history.summary.places.Count -eq 2)) 'location ingestion and history summaries'
    Check ((Request GET '/api/notifications' $user.accessToken $null).data.items[0].category -eq 'geofence') 'geofence transition creates a notification'
    $null = Request POST '/api/emergency-contacts' $user.accessToken @{name='Other contact';phone='5555555555'}
    $null = Request POST '/api/guardians' $user.accessToken @{email='guardian@example.test';permissions=@('view_location')}
    Check ((Request GET '/api/guardians' $user.accessToken $null).data.guardians[0].status -eq 'pending') 'guardian permission records'
    $templates = Request GET '/api/hr-outreach/templates' $admin.accessToken $null
    Check ($templates.data.Count -eq 3) 'original outreach templates'
    $outreach = (Request POST '/api/hr-outreach/send' $admin.accessToken @{companyName='Example';hrEmail='nobody@example.test';jobTitle='Role';subject='Example';coverLetter='Example body';sendEmail=$false}).data
    Check ((Request GET '/api/hr-outreach/logs?search=Example' $admin.accessToken $null).data[0].id -eq $outreach.id) 'outreach log without sending mail'
    $null = Request DELETE "/api/hr-outreach/logs/$($outreach.id)" $admin.accessToken $null
    $resumeFile = Join-Path $qa 'import.json'
    Set-Content -LiteralPath $resumeFile -Value '{"skills":[{"name":"PDO","category":"Backend","proficiencyLevel":85}]}'
    $imported = Invoke-RestMethod -Uri "$apiBase/api/resume-import" -Method POST -Headers @{Authorization="Bearer $($admin.accessToken)"} -Form @{file=Get-Item $resumeFile;replaceExisting='false'}
    Check ($imported.data.skillsImported -eq 1) 'transactional JSON resume import'
    $replayed = Invoke-RestMethod -Uri "$apiBase/api/resume-import" -Method POST -Headers @{Authorization="Bearer $($admin.accessToken)"} -Form @{file=Get-Item $resumeFile;replaceExisting='false'}
    Check ($replayed.data.skippedDuplicates -eq 1) 'resume duplicate protection'
    $knowledge = (Request POST '/api/chatbot/admin/knowledge' $admin.accessToken @{question='How does Acme work?';answer='Acme is a portfolio entry.'; category='Portfolio'}).data
    $answer = (Request POST '/api/chatbot/ask' $null @{query='How does Acme work?'}).data
    Check ($answer.answered -and ($answer.knowledgeItemId -eq $knowledge.id)) 'chatbot knowledge lookup'
    $conversation = (Request GET "/api/chatbot/conversations/$($answer.sessionId)" $null $null).data
    Check ($conversation.messages.Count -eq 2) 'chatbot conversation logging'
    $null = Request POST '/api/chatbot/feedback' $null @{queryId=$answer.queryId;isPositive=$true;sessionId=$answer.sessionId}
    $lead = (Request POST '/api/chatbot/leads' $null @{name='Visitor';email='visitor@example.test';projectDescription='An example project';sessionId=$answer.sessionId}).data
    Check ($lead.status -eq 'new') 'chatbot feedback and lead persistence'
    $intent = (Request POST '/api/chatbot/admin/intents' $admin.accessToken @{name='estimate';keywords='quote';fallbackResponse='Contact us for an estimate.'}).data
    Check ((Request GET '/api/chatbot/intents' $null $null).data[0].id -eq $intent.id) 'chatbot intent administration'
    $null = Request POST '/api/chatbot/admin/knowledge/auto-train' $admin.accessToken $null
    $null = Request POST '/api/register' $null $null 404
    $null = Request GET '/api/categories' $null $null 404
    Check $true 'legacy storefront endpoints removed'
} catch {
    if ($null -ne $web) { Get-Content $stderr -Tail 35; Get-Content (Join-Path $qa 'app.log') -ErrorAction SilentlyContinue }
    throw
} finally {
    if ($null -ne $web -and !$web.HasExited) { Stop-Process -Id $web.Id }
    if ($null -ne $realtime -and !$realtime.HasExited) { Stop-Process -Id $realtime.Id }
    if (!$db.HasExited) { Stop-Process -Id $db.Id }
}
