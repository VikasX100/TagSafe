# Deploy TagSafe on Render Free Tier

## What this setup does
- Deploys this PHP app as a Docker-based Render Web Service (`plan: free`).
- Uses environment variables for database and Twilio config.
- Keeps generated QR files writable inside the container.

## Important free-tier limits (Render, May 2026)
- Free web services sleep after inactivity and cold-start on next request.
- Free web services cannot use persistent disks.
- Free web services cannot send outbound SMTP on ports `25`, `465`, `587`.
- Render free does not provide free private services, so free managed MySQL on Render is not available.

Because of this:
- Use an external MySQL provider for `DB_*` values.
- For email OTP, either:
  - upgrade to paid Render web service, or
  - switch app email to an HTTP email API (SendGrid/Mailgun/Resend/etc.).

## Deploy steps
1. Push this repository to GitHub.
2. In Render Dashboard, click `New` -> `Blueprint`.
3. Select this repository (it includes `render.yaml`).
4. Enter values when prompted for secret env vars:
   - `DB_HOST`, `DB_NAME`, `DB_USER`, `DB_PASS`
   - `TWILIO_ACCOUNT_SID`, `TWILIO_AUTH_TOKEN`, `TWILIO_PHONE_NUMBER`
5. Create the service and wait for first deploy.

## Optional env vars
- `DB_PORT` defaults to `3306`.
- `DATABASE_URL` is also supported by `config/db.php` in case your provider gives a URL string.

## Post-deploy checks
1. Open your `*.onrender.com` URL.
2. Test register/login flow.
3. Test QR generation (writes to `/qrcodes` in container).
4. Test Twilio call/SMS flow.
5. If forgot-password email fails on free tier, that is expected due SMTP port blocking.
