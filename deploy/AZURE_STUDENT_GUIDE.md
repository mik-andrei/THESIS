# Azure Deployment Guide ($100 Azure for Students Budget)

This architecture is specifically sized to run comfortably inside your **$100 Azure for Students** credit—often **$0/month** for the first 12 months under the student free-tier allowances, or **~$12–$15/month** if billed against the $100 credit (giving 6–8+ months even if left running 24/7, and much longer if stopped overnight).

---

## Budget Breakdown ($100 Student Credit)

| Resource | Recommended Tier | Estimated Cost | Cost-Saving Tip |
|---|---|---|---|
| **Azure App Service (Web + API)** | **Linux, PHP 8.2, Free `F1`** (or **`B1` Basic**) | **$0/mo** (`F1`) or Free 12 mo in Azure for Students | Start with `F1` Free or `B1` student free allowance. |
| **Azure Database for MySQL – Flexible Server** | **Workload: Development** -> **Burstable `Standard_B1ms`** (1 vCore, 2 GiB RAM, 20 GB Storage) | **$0/mo** (750 hrs/mo free for 12 mo on eligible Student accounts) or **~$12.50/mo** | Click **Stop** on the MySQL server in Azure Portal when not testing for up to 7 days—compute billing pauses to **$0/hr** while stopped! |
| **Region** | **Southeast Asia (Singapore)** or **East Asia (Hong Kong)** | Lowest latency from the Philippines | Keep **both** Web App and MySQL in the **same region** so Web-to-DB bandwidth is $0 and fast (<5ms). |

---

## Step 1: Create the Public MySQL Database on Azure

1. Open [Azure Portal](https://portal.azure.com) -> search **"Azure Database for MySQL flexible servers"** -> **Create**.
2. Choose **Flexible server** -> select **Development (For hobby or development projects)** so it defaults to **`Burstable, B1ms`**.
3. Configure:
   - **Resource group:** `rg-thesis-attendance`
   - **Server name:** e.g. `thesis-attendance-db` (your public host becomes `thesis-attendance-db.mysql.database.azure.com`)
   - **Region:** `Southeast Asia`
   - **MySQL version:** `8.0`
   - **Authentication:** *MySQL authentication only* -> set Admin username (e.g. `mysqladmin`) and a strong password.
4. Click **Next: Networking**:
   - Select **Public access (allowed IP addresses)**.
   - Check **"Allow public access from any Azure service within Azure to this server"** (lets Azure App Service connect).
   - Click **"+ Add current client IP address"** (lets your laptop / MySQL Workbench connect). If presenting on school Wi-Fi, add your hotspot IP or temporarily allow your presentation IP.
5. Click **Review + create** -> **Create**.
6. Once deployed, import the schema & seed data from your terminal or MySQL Workbench:
   ```powershell
   mysql -h thesis-attendance-db.mysql.database.azure.com -u mysqladmin -p --ssl-mode=REQUIRED < database/schema.sql
   mysql -h thesis-attendance-db.mysql.database.azure.com -u mysqladmin -p --ssl-mode=REQUIRED < database/seed.sql
   ```

---

## Step 2: Create Azure App Service (Web + Backend API)

1. In Azure Portal -> search **"App Services"** -> **Create** -> **Web App**.
2. Configure:
   - **Resource group:** `rg-thesis-attendance`
   - **Name:** e.g. `thesis-attendance-app` (`https://thesis-attendance-app.azurewebsites.net`)
   - **Publish:** `Code`
   - **Runtime stack:** `PHP 8.2` (or `PHP 8.3`)
   - **Operating System:** `Linux`
   - **Region:** `Southeast Asia`
   - **Pricing plan:** `Free F1` (or `Basic B1`)
3. After creation, go to **App Service -> Settings -> Environment variables** and add:
   - `DB_HOST` = `thesis-attendance-db.mysql.database.azure.com`
   - `DB_PORT` = `3306`
   - `DB_NAME` = `thesis_attendance`
   - `DB_USER` = `mysqladmin`
   - `DB_PASS` = `<your-mysql-password>`
   - `DB_SSL_MODE` = `REQUIRED`
   - `APP_TIMEZONE` = `Asia/Manila`
   - `HARDWARE_API_KEY` = `<generate-a-random-secret-key>`
   - `ADMIN_REG_CODE` = `THESIS-ADMIN-2026`
   - `TEACHER_REG_CODE` = `THESIS-TEACHER-2026`
   - `GATE_REG_CODE` = `THESIS-GATE-2026`
4. Click **Apply** -> **Confirm**.

---

## Step 3: Auto-Deploy from GitHub (`mik-andrei/THESIS`)

1. In your Azure Web App -> **Deployment Center** -> select **GitHub** (or download the **Publish Profile** from the Web App **Overview** blade).
2. In your GitHub repo (`https://github.com/mik-andrei/THESIS`):
   - Go to **Settings -> Secrets and variables -> Actions**:
     - Add Secret **`AZURE_WEBAPP_PUBLISH_PROFILE`** = paste the contents of the downloaded `.PublishSettings` XML file.
     - Add Variable **`AZURE_WEBAPP_NAME`** = your Azure Web App name (e.g. `thesis-attendance-app`).
3. Every `git push origin main` automatically deploys `./web` to Azure via `.github/workflows/azure-webapps-php.yml`!
4. Verify your cloud connection by visiting:
   `https://<your-app>.azurewebsites.net/api/health.php`
