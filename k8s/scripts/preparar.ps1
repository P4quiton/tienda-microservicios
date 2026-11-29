$ErrorActionPreference = 'Stop'
$utf8 = New-Object System.Text.UTF8Encoding($false)
$OutputEncoding = $utf8
[Console]::OutputEncoding = $utf8
Set-Location (Join-Path $PSScriptRoot '..\..')
if ((kubectl config current-context) -ne 'docker-desktop') { throw 'Contexto incorrecto: se requiere docker-desktop.' }
function Kube { & kubectl @args; if ($LASTEXITCODE -ne 0) { throw 'kubectl fallo.' } }
function Ensure-Secret([string]$Name, [hashtable]$Data) {
    $existing = & kubectl -n tienda get secret $Name --ignore-not-found -o json
    if ($LASTEXITCODE -ne 0) { throw "No se pudo consultar $Name" }
    if ($existing) {
        $parsed = ($existing -join "`n") | ConvertFrom-Json
        foreach ($key in $Data.Keys) {
            if ($parsed.data.$key -cne $Data[$key]) { throw "El Secret $Name difiere. No se sobrescribira." }
        }
        Write-Host "Secret $Name ya existe y coincide."
        return
    }
    $payload = @{apiVersion='v1';kind='Secret';metadata=@{name=$Name;namespace='tienda'};type='Opaque';data=$Data} | ConvertTo-Json -Depth 8 -Compress
    $payload | & kubectl create -f -
    if ($LASTEXITCODE -ne 0) { throw "No se pudo crear $Name" }
}
function Config-File([string]$Name,[string]$Source) {
    $json = & kubectl -n tienda create configmap $Name "--from-file=$Source" --dry-run=client -o json
    if ($LASTEXITCODE -ne 0) { throw "No se pudo preparar $Name" }
    ($json -join "`n") | & kubectl apply --server-side -f -
    if ($LASTEXITCODE -ne 0) { throw "No se pudo aplicar $Name" }
}
$resolved = & docker compose config --format json
if ($LASTEXITCODE -ne 0) { throw 'Docker Compose config fallo.' }
$compose = ($resolved -join "`n") | ConvertFrom-Json
$mapping = @'
{
  "postgres": {
    "POSTGRES_USER": "POSTGRES_USER",
    "POSTGRES_PASSWORD": "POSTGRES_PASSWORD",
    "POSTGRES_USUARIOS_PASSWORD": "POSTGRES_USUARIOS_PASSWORD",
    "POSTGRES_PRODUCTOS_PASSWORD": "POSTGRES_PRODUCTOS_PASSWORD",
    "POSTGRES_ENVIOS_PASSWORD": "POSTGRES_ENVIOS_PASSWORD",
    "POSTGRES_INVENTARIO_PASSWORD": "POSTGRES_INVENTARIO_PASSWORD",
    "POSTGRES_CARRITO_PASSWORD": "POSTGRES_CARRITO_PASSWORD",
    "POSTGRES_PEDIDOS_PASSWORD": "POSTGRES_PEDIDOS_PASSWORD",
    "POSTGRES_PAGOS_PASSWORD": "POSTGRES_PAGOS_PASSWORD"
  },
  "mongodb": {
    "MONGO_INITDB_ROOT_USERNAME": "MONGO_INITDB_ROOT_USERNAME",
    "MONGO_INITDB_ROOT_PASSWORD": "MONGO_INITDB_ROOT_PASSWORD",
    "MONGO_RESENAS_PASSWORD": "MONGO_RESENAS_PASSWORD"
  },
  "api-usuarios": {
    "APP_KEY": "USUARIOS_APP_KEY",
    "DB_PASSWORD": "POSTGRES_USUARIOS_PASSWORD"
  },
  "api-productos": {
    "APP_KEY": "PRODUCTOS_APP_KEY",
    "DB_PASSWORD": "POSTGRES_PRODUCTOS_PASSWORD"
  },
  "api-envios": {
    "DB_PASSWORD": "POSTGRES_ENVIOS_PASSWORD",
    "SERVICE_TOKEN_PEDIDOS_ENVIOS": "SERVICE_TOKEN_PEDIDOS_ENVIOS",
    "SERVICE_TOKEN_ENVIOS_PEDIDOS": "SERVICE_TOKEN_ENVIOS_PEDIDOS"
  },
  "api-inventario": {
    "DB_PASSWORD": "POSTGRES_INVENTARIO_PASSWORD",
    "SERVICE_TOKEN_PEDIDOS_INVENTARIO": "SERVICE_TOKEN_PEDIDOS_INVENTARIO"
  },
  "api-carrito": {
    "DB_PASSWORD": "POSTGRES_CARRITO_PASSWORD",
    "SERVICE_TOKEN_PEDIDOS_CARRITO": "SERVICE_TOKEN_PEDIDOS_CARRITO"
  },
  "api-pedidos": {
    "APP_KEY": "PEDIDOS_APP_KEY",
    "DB_PASSWORD": "POSTGRES_PEDIDOS_PASSWORD",
    "SERVICE_TOKEN_PEDIDOS_CARRITO": "SERVICE_TOKEN_PEDIDOS_CARRITO",
    "SERVICE_TOKEN_PEDIDOS_INVENTARIO": "SERVICE_TOKEN_PEDIDOS_INVENTARIO",
    "SERVICE_TOKEN_PEDIDOS_PAGOS": "SERVICE_TOKEN_PEDIDOS_PAGOS",
    "SERVICE_TOKEN_PEDIDOS_ENVIOS": "SERVICE_TOKEN_PEDIDOS_ENVIOS",
    "SERVICE_TOKEN_PAGOS_PEDIDOS": "SERVICE_TOKEN_PAGOS_PEDIDOS",
    "SERVICE_TOKEN_ENVIOS_PEDIDOS": "SERVICE_TOKEN_ENVIOS_PEDIDOS"
  },
  "api-pagos": {
    "DB_PASSWORD": "POSTGRES_PAGOS_PASSWORD",
    "SERVICE_TOKEN_PEDIDOS_PAGOS": "SERVICE_TOKEN_PEDIDOS_PAGOS",
    "SERVICE_TOKEN_PAGOS_PEDIDOS": "SERVICE_TOKEN_PAGOS_PEDIDOS"
  },
  "api-resenas": {
    "MONGO_PASSWORD": "MONGO_RESENAS_PASSWORD"
  }
}
'@ | ConvertFrom-Json
# Validate inputs before creating resources.
foreach ($svc in $mapping.PSObject.Properties) {
    foreach ($entry in $svc.Value.PSObject.Properties) {
        $value = [string]$compose.services.($svc.Name).environment.($entry.Name)
        if ([string]::IsNullOrWhiteSpace($value) -or $value -match '^REPLACE') { throw "Falta una credencial de $($svc.Name): $($entry.Name)" }
    }
}
$privatePath = 'api-usuarios/storage/keys/jwt-private.pem'
$publicPath = 'api-usuarios/storage/keys/jwt-public.pem'
foreach ($path in @($privatePath,$publicPath,'infra/postgres/init','infra/postgres/pg_hba.conf','infra/mongodb/init','frontend-tienda/nginx.conf')) {
    if (!(Test-Path $path)) { throw "Falta $path" }
}
$dns = (& kubectl -n kube-system get svc kube-dns -o jsonpath='{.spec.clusterIP}') -join ''
if ($LASTEXITCODE -ne 0 -or !$dns) { throw 'No se pudo obtener DNS de Kubernetes.' }
$core = (& kubectl -n kube-system get configmap coredns -o json) -join "`n"
if ($LASTEXITCODE -ne 0) { throw 'No se pudo consultar CoreDNS.' }
$corefile = ($core | ConvertFrom-Json).data.Corefile
if ($corefile -notmatch '(?m)^\s*kubernetes\s+([a-zA-Z0-9.-]+)') { throw 'No se pudo detectar el dominio DNS.' }
$domain = $Matches[1]
$nginx = [IO.File]::ReadAllText((Resolve-Path 'frontend-tienda/nginx.conf').Path)
if (!$nginx.Contains('resolver 127.0.0.11')) { throw 'El resolver de Nginx no coincide con la configuracion revisada.' }
$nginx = $nginx.Replace('resolver 127.0.0.11', "resolver $dns")
$nginx = [regex]::Replace($nginx, 'http://(api-[a-z]+):([0-9]+)', ('http://$1.tienda.svc.' + $domain + ':$2'))
Kube apply -f k8s/namespace.yaml
foreach ($svc in $mapping.PSObject.Properties) {
    $data = @{}
    foreach ($entry in $svc.Value.PSObject.Properties) {
        $value = [string]$compose.services.($svc.Name).environment.($entry.Name)
        $data[$entry.Name] = [Convert]::ToBase64String($utf8.GetBytes($value))
    }
    Ensure-Secret ($svc.Name + '-secret') $data
}
Ensure-Secret 'jwt-private' @{'jwt-private.pem'=[Convert]::ToBase64String([IO.File]::ReadAllBytes((Resolve-Path $privatePath).Path))}
Ensure-Secret 'jwt-public' @{'jwt-public.pem'=[Convert]::ToBase64String([IO.File]::ReadAllBytes((Resolve-Path $publicPath).Path))}
Config-File 'postgres-init' 'infra/postgres/init'
Config-File 'postgres-hba' 'infra/postgres/pg_hba.conf'
Config-File 'mongodb-init' 'infra/mongodb/init'
$temp = [IO.Path]::GetTempFileName()
try {
    [IO.File]::WriteAllText($temp, ($nginx -replace "`r`n", "`n"), $utf8)
    Config-File 'frontend-nginx' "default.conf=$temp"
} finally { Remove-Item $temp -Force }
Remove-Variable resolved,compose,data,value -ErrorAction SilentlyContinue
Write-Host 'Configuracion preparada. No se han iniciado bases de datos ni aplicaciones.'
