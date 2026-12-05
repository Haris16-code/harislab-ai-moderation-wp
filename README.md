# HarisLab AI Moderation

**Real-time AI comment, posts and image moderation across 100+ languages.**

Powered by [HarisLab Connect](https://connect.harislab.tech/) (`harislab-moderation-v1`), **HarisLab AI Moderation** automatically moderates your WordPress **comments**, **posts**, and **uploaded images** before harmful content ever reaches your visitors. Whether a visitor leaves an abusive comment, an author submits a post with unsafe text or imagery, or someone uploads an inappropriate file to your Media Library, the plugin scans it in real time and routes it to the exact status or category you choose.

> **Claim 2,500 Free Credits Each Month**
> Start moderating for free with **2,500 monthly request credits** on the HarisLab Connect Starter plan, with no credit card required.
> [Get Your Free API Key →](https://connect.harislab.tech/auth/register?product=moderation)

### [Download WordPress Plugin (.zip) →](https://github.com/Haris16-code/harislab-ai-moderation/releases/latest)

---

## Why HarisLab AI Moderation?

* **Real-Time Low-Latency Inference**
  Built on an optimized inference pipeline that evaluates comments, posts, and images in milliseconds, preventing checkout, form, or comment submission delays on high-traffic WordPress sites.

* **Predictable, Cost-Effective Scaling**
  Start free with 2,500 monthly moderation credits and upgrade to fixed, transparent tiers as your community grows, eliminating the unpredictable per-token surcharges of general-purpose LLM APIs.

* **High-Precision Context Detection**
  Purpose-trained across 100+ languages to catch NSFW and sexual content, violence and gore, weapons and drugs, hate and harassment, self-harm, threats, extortion, and illegal activity, while avoiding false positives on legitimate technical or community discussions.

---

## Key Features & AI Capabilities

### 7-Class Deterministic Safety Classification
Every comment, post, and image is evaluated across standardized safety classes:
- **Safe**: Clean content approved or published automatically.
- **Hate & Harassment**: Hate speech, slurs, bullying, and targeted harassment.
- **NSFW (Sexual Content)**: Explicit sexual text or adult imagery.
- **Violence & Gore**: Graphic violence, gore, and physical abuse.
- **Weapons & Drugs**: Illicit drugs, firearms, and dangerous weapons content.
- **Self-Harm**: Suicide or self-injury encouragement or instruction.
- **Threats & Illegal Activity**: Credible threats, extortion, and severe illegal acts.

### 100+ Languages Supported
- Automatic language detection (`detected_language`) for comments and posts written in any language.
- Automatic translation support (`translate=true`) for multimodal image captions.

### Comment Moderation
- **Real-Time Screening (`preprocess_comment`)**: Evaluates comments before they are published.
- **Re-Moderation on Edits (`edit_comment`)**: Automatically re-scans comments whenever they are edited.
- **Category-Based Routing (Recommended)** or **Flagged Status Mode**:
  - Route flagged comments into dedicated WordPress Admin filter categories (**Hate & Harassment**, **NSFW (Sexual Content)**, **Violence & Gore**, **Weapons & Drugs**, **Self-Harm**, **Threats & Illegal Activity**) or standard WordPress statuses (`Pending for review`, `Spam`, `Trash`, `Block immediately` via `wp_die()`).
  - Enable or disable individual safety categories with one click.
- **Frontend Inline Notice Banner**: Displays a clear, professional notice above the comment form explaining why a comment was blocked or held and auto-scrolls smoothly to the banner (can be toggled on/off in settings).
- **Existing Comment Scanner**: Batch-scan all unscanned existing comments (up to 16 items per request via `/v1/moderations/batch`) with a live progress modal.

### Post & Image Moderation
- **Pending-to-Publish Workflow**: Holds newly submitted or updated posts as `Pending`, scans title, excerpt, body text, and attached/uploaded images, and automatically publishes if **Safe** (or routes to your configured category/status if **Unsafe**).
- **Re-Moderation on Edits (`save_post`)**: Automatically re-checks posts whenever they are updated.
- **Direct Image & Multimodal Scanning (`/v1/moderate/upload`)**:
  - Scans featured images, attached media, and inline post images (**JPEG, PNG, WEBP up to 15 MB**).
  - Optional toggle to **block unsafe images immediately during Media Library upload** (`wp_handle_upload_prefilter`).
  - Uploaded images are processed in memory and **never stored** by HarisLab Connect.
- **Block Editor (Gutenberg) & Classic Editor Notices**: Displays instant, dismissible notices in the post editor and a **HarisLab AI Moderation** meta box with one-click **Re-scan with HarisLab AI**.
- **Existing Post Scanner**: Scan unscanned existing posts (including their images) with a live progress modal.

### Overview, Logs & Live Account Usage
- **Overview & Logs**:
  - Summary cards for **Total Scanned**, **Verified Safe**, and **Flagged Unsafe**.
  - Timeframe breakdown for **Today Blocked**, **Last 7 Days Blocked**, **Last 30 Days Blocked**, and **Last 90 Days Blocked**.
  - Paginated moderation activity log (`20`, `50`, `100`, or `200` rows per page) with timeframe filtering.
- **Account & Usage (`GET /v1/usage`)**:
  - Consumes **0 credits** to fetch live telemetry.
  - Displays your active plan, monthly credits used/remaining, usage percentage bar, request breakdown (moderation vs. translation), rate & payload limits (`text_rpm`, `image_rpm`, `max_batch_size`, `max_text_chars`, `max_image_mb`, `max_api_keys`), and included plan features.
  - One-click upgrade link for Starter (Free) users.

---

## Security & Privacy

- **AES-256-GCM Encrypted API Key Storage**: Your HarisLab API key is encrypted using PHP OpenSSL `AES-256-GCM` (with `AES-256-CBC` + `HMAC-SHA256` fallback) keyed from your WordPress `AUTH_KEY` and `SECURE_AUTH_KEY` salts before saving to `wp_options`.
- **Zero Client-Side Exposure**: The decrypted API key is never rendered in HTML inputs, JavaScript, or logs.
- **In-Memory Image Processing**: Images sent to `/v1/moderate/upload` are analyzed in memory and never persisted on HarisLab servers.

---

## How It Works

1. **New or Edited Comment**:
   - Intercepted before insertion (`preprocess_comment`) or upon edit (`edit_comment`).
   - Sent to `POST https://connect.harislab.tech/v1/moderations` using `harislab-moderation-v1`.
   - Routed to **Approved**, a dedicated **HarisLab Category**, **Pending**, **Spam**, **Trash**, or **Blocked (`wp_die()`)** according to your rules.
2. **New or Edited Post**:
   - Held briefly as `pending` during `wp_insert_post_data`.
   - `save_post` scans post text (`/v1/moderations`) and local/external images (`/v1/moderate/upload` & `/v1/moderations/batch`).
   - Auto-publishes if **Safe**, or routes to the matching **HarisLab Category**, **Draft**, **Pending**, or **Trash** if **Unsafe**.

---

## Installation & Quick Start

1. [Download the latest plugin `.zip`](https://github.com/YOUR_USERNAME/harislab-ai-moderation/releases/latest) (or upload the `harislab-ai-moderation` folder to `/wp-content/plugins/`).
2. In WordPress Admin, go to **Plugins → Add New → Upload Plugin**, upload the `.zip`, and click **Activate**.
3. Open **HarisLab AI → API Setup** in the WordPress Admin sidebar:
   - **Step 1**: Register or log in at [connect.harislab.tech/auth/register?product=moderation](https://connect.harislab.tech/auth/register?product=moderation) to claim **2,500 free credits/month**.
   - **Step 2**: Go to [connect.harislab.tech/moderation/keys](https://connect.harislab.tech/moderation/keys) and click **Create API**.
   - **Step 3**: Copy your API key, paste it into the plugin, click **Encrypt & Save API Key**, and run **Test Connection**.

---

## Screenshots

<p align="center">
  <strong>Overview & Moderation Logs</strong><br />
  <img src="docs/screenshots/overview-and-logs.png" alt="HarisLab AI Moderation Overview and Logs" width="760" />
</p>
<p align="center">
  <strong>Comment Moderation & Category Rules</strong><br />
  <img src="docs/screenshots/comments-moderation.png" alt="HarisLab AI Moderation Comment Moderation Settings" width="760" />
</p>
<p align="center">
  <strong>Post & Image Moderation Settings</strong><br />
  <img src="docs/screenshots/posts-moderation.png" alt="HarisLab AI Moderation Post and Image Settings" width="760" />
</p>

---

## Requirements

- **WordPress**: 5.8 or higher
- **PHP**: 7.4 or higher (with `openssl` and `curl` extensions enabled)
- **HarisLab Connect API Key** (Free Starter plan includes 2,500 credits/month)

---

## Plugin Structure

```text
harislab-ai-moderation/
├── harislab-ai-moderation.php          # Plugin bootstrap, defaults, activation & schema migration
├── uninstall.php                       # Clean removal of options, transients & custom log table
├── README.md                           # Documentation
├── includes/
│   ├── class-crypto.php                # AES-256-GCM encryption/decryption for API key
│   ├── class-api-client.php            # Client for /v1/moderations, /v1/moderate/upload, /v1/moderations/batch, /v1/usage
│   ├── class-logger.php                # Custom {prefix}harislab_moderation_logs table, stats & pagination
│   ├── class-comment-moderator.php     # Real-time, edit, bulk, category views & frontend notice handlers
│   ├── class-post-moderator.php        # Post hold/publish, image upload scanning, meta box & category views
│   └── class-admin.php                 # Admin sidebar UI, AJAX batch scanner, usage & help tabs
└── assets/
    ├── css/admin.css                   # Geist Sans admin UI, #0384c6 theme, modal & responsive layout
    └── js/admin.js                     # Decision mode toggles, AJAX scanner modal, Gutenberg notices
```

---

## Support & Resources

- **Get Free API Key (2,500 Credits/Month)**: [https://connect.harislab.tech/auth/register?product=moderation](https://connect.harislab.tech/auth/register?product=moderation)
- **Manage API Keys**: [https://connect.harislab.tech/moderation/keys](https://connect.harislab.tech/moderation/keys)
- **Upgrade Plans (Pro & Business)**: [https://connect.harislab.tech/moderation/plan](https://connect.harislab.tech/moderation/plan)
- **Contact Support**: [https://connect.harislab.tech/moderation/support](https://connect.harislab.tech/moderation/support)

---

## License

This plugin is licensed under the **GNU General Public License v3.0 (GPL-3.0)**. See the [LICENSE](LICENSE) file for details.
