# Deploy Modular Gunworks theme and/or MGW Social plugin to Lightsail WordPress.
# Default is Social-only so routine Social updates never wipe the theme.
#
# Usage:
#   .\deploy-to-lightsail.ps1                 # Social plugin only (safe default)
#   .\deploy-to-lightsail.ps1 -Target Social
#   .\deploy-to-lightsail.ps1 -Target Theme
#   .\deploy-to-lightsail.ps1 -Target Both

param(
    [ValidateSet('Social', 'Theme', 'Both')]
    [string]$Target = 'Social'
)

$keyPath = "C:\Users\micha\.ssh\LightsailDefaultKey-us-east-2.pem"
$packageRoot = "C:\Users\micha\modulargunworksllc.github.io\wordpress-package"
$themePath = Join-Path $packageRoot "modulargunworks"
$pluginPath = Join-Path $packageRoot "mgw-social"
$remote = "bitnami@3.22.205.235"
$remoteTheme = "/opt/bitnami/wordpress/wp-content/themes/modulargunworks"
$remotePlugin = "/opt/bitnami/wordpress/wp-content/plugins/mgw-social"

function Assert-ThemePackageComplete {
    # True-north theme (May 21 / 79b7ca0): native Woo single product, custom archive + pages.
    $requiredThemeFiles = @(
        "functions.php",
        "header.php",
        "footer.php",
        "style.css",
        "page-about.php",
        "page-brands.php",
        "page-contact.php",
        "inc\store-info.php",
        "woocommerce\archive-product.php",
        "assets\css\woocommerce.css"
    )
    foreach ($rel in $requiredThemeFiles) {
        $full = Join-Path $themePath $rel
        if (-not (Test-Path $full)) {
            Write-Host "ABORT: theme package is incomplete. Missing: $rel" -ForegroundColor Red
            Write-Host "Refusing to deploy so we do not wipe live templates again." -ForegroundColor Red
            exit 1
        }
    }
    $phpCount = (Get-ChildItem $themePath -Recurse -Filter *.php | Measure-Object).Count
    if ($phpCount -lt 25) {
        Write-Host "ABORT: theme package looks sparse ($phpCount PHP files). Expected >= 25." -ForegroundColor Red
        exit 1
    }
}

function Fix-RemotePerms([string]$RemotePath) {
    $cmd = "sudo chown -R bitnami:daemon $RemotePath; sudo find $RemotePath -type d -exec chmod 755 {} \; ; sudo find $RemotePath -type f -exec chmod 644 {} \;"
    ssh -o StrictHostKeyChecking=accept-new -i $keyPath $remote $cmd
    if ($LASTEXITCODE -ne 0) { exit $LASTEXITCODE }
}

function Deploy-Theme {
    Assert-ThemePackageComplete
    Write-Host "Deploying theme (atomic staging swap)..." -ForegroundColor Cyan
    ssh -o StrictHostKeyChecking=accept-new -i $keyPath $remote "rm -rf /tmp/modulargunworks && mkdir -p /tmp/modulargunworks"
    scp -r -o StrictHostKeyChecking=accept-new -i $keyPath "$themePath\*" "${remote}:/tmp/modulargunworks/"
    if ($LASTEXITCODE -ne 0) { exit $LASTEXITCODE }

    $sshTheme = @"
set -e
STAGE=/tmp/modulargunworks
THEME=$remoteTheme
BAK=/home/bitnami/mgw-theme-deploy-bak-`$(date +%Y%m%d-%H%M%S)
test -f `$STAGE/style.css
test -f `$STAGE/page-about.php
test -f `$STAGE/woocommerce/archive-product.php
test -f `$STAGE/inc/store-info.php
PHP_COUNT=`$(find `$STAGE -name '*.php' | wc -l)
test "`$PHP_COUNT" -ge 25
sudo mv "`$THEME" "`$BAK"
sudo mv "`$STAGE" "`$THEME"
sudo chown -R bitnami:daemon "`$THEME"
sudo find "`$THEME" -type d -exec chmod 755 {} \;
sudo find "`$THEME" -type f -exec chmod 644 {} \;
sudo -u daemon test -r "`$THEME/style.css"
echo THEME_DEPLOY_OK BAK=`$BAK
"@
    $sshTheme = $sshTheme -replace "`r`n", "`n"
    ssh -o StrictHostKeyChecking=accept-new -i $keyPath $remote $sshTheme
    if ($LASTEXITCODE -ne 0) { exit $LASTEXITCODE }
}

function Deploy-Social {
    if (-not (Test-Path (Join-Path $pluginPath "mgw-social.php"))) {
        Write-Host "ABORT: missing mgw-social/mgw-social.php" -ForegroundColor Red
        exit 1
    }
    Write-Host "Deploying MGW Social plugin only (theme untouched)..." -ForegroundColor Cyan
    ssh -o StrictHostKeyChecking=accept-new -i $keyPath $remote "rm -rf /tmp/mgw-social && mkdir -p /tmp/mgw-social"
    scp -r -o StrictHostKeyChecking=accept-new -i $keyPath "$pluginPath\*" "${remote}:/tmp/mgw-social/"
    if ($LASTEXITCODE -ne 0) { exit $LASTEXITCODE }

    $sshPlugin = @"
set -e
STAGE=/tmp/mgw-social
PLUGIN=$remotePlugin
# Never touch the theme path
test -f `$STAGE/mgw-social.php
if [ -d "`$PLUGIN" ]; then
  sudo rm -rf "`$PLUGIN"
fi
sudo mv "`$STAGE" "`$PLUGIN"
sudo chown -R bitnami:daemon "`$PLUGIN"
sudo find "`$PLUGIN" -type d -exec chmod 755 {} \;
sudo find "`$PLUGIN" -type f -exec chmod 644 {} \;
test -d /opt/bitnami/wordpress/wp-content/themes/modulargunworks
test -f /opt/bitnami/wordpress/wp-content/themes/modulargunworks/style.css
echo SOCIAL_DEPLOY_OK theme_still_present=yes
"@
    $sshPlugin = $sshPlugin -replace "`r`n", "`n"
    ssh -o StrictHostKeyChecking=accept-new -i $keyPath $remote $sshPlugin
    if ($LASTEXITCODE -ne 0) { exit $LASTEXITCODE }
}

Write-Host "Target: $Target" -ForegroundColor Yellow
switch ($Target) {
    'Theme'  { Deploy-Theme }
    'Social' { Deploy-Social }
    'Both'   { Deploy-Theme; Deploy-Social }
}

Write-Host "Done!" -ForegroundColor Green
if ($Target -eq 'Social' -or $Target -eq 'Both') {
    Write-Host "Social: activate if needed, then Social > Settings (Meta + AI keys)."
}
if ($Target -eq 'Theme' -or $Target -eq 'Both') {
    Write-Host "Theme deployed with May-21-shaped completeness guards + bitnami:daemon perms."
}
