# SSH to Lightsail — Troubleshooting

## Quick test (run in PowerShell, not Cursor terminal)

```powershell
ssh modulargunworks
```

If that fails, try with explicit options:

```powershell
ssh -i C:\Users\micha\.ssh\LightsailDefaultKey-us-east-2.pem bitnami@3.22.205.235
```

---

## Common issues

### 1. Wrong SSH key (most likely with a new instance)

When you create a **new** Lightsail instance, you must use the key tied to that instance.

- Go to **Lightsail** → **Account** → **SSH keys** (or instance → **Connect**)
- Download the **Ohio (us-east-2)** default key if you don’t have it
- Save it as `C:\Users\micha\.ssh\LightsailDefaultKey-us-east-2.pem`
- If you used a **custom** key when creating the instance, use that key instead

### 2. Key permissions (Windows)

```powershell
icacls "C:\Users\micha\.ssh\LightsailDefaultKey-us-east-2.pem" /inheritance:r /grant:r "$($env:USERNAME):(R)"
icacls "C:\Users\micha\.ssh\config" /inheritance:r /grant:r "$($env:USERNAME):(R)"
```

### 3. SSH port blocked

- **Lightsail** → instance → **Networking** → confirm **SSH (22)** is allowed
- Check any VPN, corporate firewall, or router blocking port 22

### 4. Wrong username

Bitnami WordPress uses `bitnami`. Try:

```powershell
ssh -i C:\Users\micha\.ssh\LightsailDefaultKey-us-east-2.pem bitnami@3.22.205.235
```

### 5. Connection timeout

- Confirm the instance is **Running**
- Confirm IP **3.22.205.235** is correct in the Lightsail console
- Ping test: `ping 3.22.205.235` (ICMP may be blocked even if SSH works)

---

## Diagnostic commands (run and share output)

```powershell
# 1. Key exists?
Test-Path "C:\Users\micha\.ssh\LightsailDefaultKey-us-east-2.pem"

# 2. Verbose SSH (shows where it fails)
ssh -v -i C:\Users\micha\.ssh\LightsailDefaultKey-us-east-2.pem bitnami@3.22.205.235
```

---

## Lightsail browser SSH (fallback)

If terminal SSH never works:

1. Open instance in Lightsail
2. Click **Connect** (or the orange terminal icon)
3. Use the in-browser SSH session to run commands
4. Deploy the theme with SCP from your machine or by pasting files
