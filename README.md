# 🗄️ Database Design Assistant

An AI-powered web tool that guides you through the complete database design workflow — from a plain-text project description to a fully normalized SQL schema with ER diagrams.

Built with **PHP**, **MySQL**, and **Groq LLM** (`openai/gpt-oss-120b`), this tool automates the tedious parts of database modeling while keeping the user in control at every step.

---

## 📖 Table of Contents

- [Features](#-features)
- [Tech Stack](#-tech-stack)
- [Prerequisites](#-prerequisites)
- [Installation](#-installation)
- [Workflow](#-workflow)
- [Project Structure](#-project-structure)
- [How It Works](#-how-it-works)
- [Groq API Notes](#-groq-api-notes)
- [Troubleshooting](#-troubleshooting)
- [Security](#-security)
- [Contributing](#-contributing)
- [License](#-license)
- [Author](#-author)

---

## ✨ Features

- **📝 Business Rules Extraction** — Extracts structured business rules from plain-text project descriptions using Groq LLM.
- **🏛️ ERAC Modeling** — Identifies Entities, Relationships, Attributes, and Constraints from the extracted rules.
- **🔍 Missing Rules Detection** — Discovers implicit business rules that are not explicitly stated in the original description.
- **📐 Normalization Explanation** — Step-by-step 0NF → 1NF → 2NF → 3NF transformation with realistic sample data and anomaly explanations.
- **✅ ERAC Review** — Interactive selection interface where the user confirms which base and derived components to keep.
- **📊 ER Diagram** — Auto-generated [Mermaid.js](https://mermaid.js.org) diagram with PK/FK labels and cardinality annotations.
- **🧾 SQL Generation** — Complete SQL schema including `CREATE TABLE`, `ALTER TABLE`, triggers, views, roles, and sample `SELECT` queries.
- **🎨 Modern UI** — Gradient cards, syntax highlighting, pill badges, and responsive design throughout.

---

## 🛠️ Tech Stack

| Layer | Technology |
| :--- | :--- |
| **Backend** | PHP (>= 7.4) with MySQLi |
| **Database** | MySQL / MariaDB |
| **AI Provider** | [Groq](https://groq.com) — model `openai/gpt-oss-120b` |
| **Diagrams** | [Mermaid.js](https://mermaid.js.org) |
| **Syntax Highlight** | [highlight.js](https://highlightjs.org) |
| **Frontend** | Vanilla HTML, CSS, JavaScript |
| **Web Server** | Apache (XAMPP / WAMP / MAMP / native) |

---

## 📋 Prerequisites

Before you begin, make sure you have:

- **Apache** web server (XAMPP, WAMP, MAMP, or native Apache)
- **MySQL** or **MariaDB** database server
- **PHP 7.4 or higher** with the following extensions enabled:
  - `mysqli`
  - `curl`
  - `json`
  - `session`
- **Groq API key** — get one for free at [console.groq.com/keys](https://console.groq.com/keys)
- **Git** (for cloning the repository)

---

## 🚀 Installation

### 1. Clone the repository

```bash
git clone https://github.com/TurgayBU/database_design_assistant.git
cd database_design_assistant
```

### 2. Move to your web server's document root

**macOS (XAMPP):**
```bash
mv database_design_assistant /Applications/XAMPP/xamppfiles/htdocs/db-design-assistant
```

**Windows (XAMPP):**
```bash
move database_design_assistant C:\xampp\htdocs\db-design-assistant
```

**Linux (LAMP):**
```bash
sudo mv database_design_assistant /var/www/html/db-design-assistant
```

### 3. Start Apache and MySQL

- **XAMPP:** Open XAMPP Control Panel → Start **Apache** and **MySQL**
- **MAMP:** Open MAMP → Start Servers
- **Native:** `sudo systemctl start apache2 mysql`

### 4. Create `config.php`

Create a file named `config.php` in the project root (this file is **gitignored** and must never be committed):

```php
<?php
$host   = 'localhost';
$user   = 'root';
$pass   = '';
$dbname = 'db_design';

$connection = new mysqli($host, $user, $pass, $dbname);
if ($connection->connect_error) {
    die("Connection failed: " . $connection->connect_error);
}

// Groq API key — get yours at https://console.groq.com/keys
$api_key3 = "gsk_xxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxx";
```

> ⚠️ **Security warning:** Never commit `config.php`. It contains your Groq API key.

### 5. Create the database

Open phpMyAdmin (`http://localhost/phpmyadmin`) or use the CLI:

```bash
mysql -u root -p
```

Then run:

```sql
CREATE DATABASE db_design CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
```

### 6. Create the required tables

The project uses the following tables. Create them via phpMyAdmin or by running the SQL below:

```sql
-- Projects and generations
CREATE TABLE IF NOT EXISTS generations (
    id INT AUTO_INCREMENT PRIMARY KEY,
    input_rules TEXT,
    generated_tables LONGTEXT,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE IF NOT EXISTS entities (
    id INT AUTO_INCREMENT PRIMARY KEY,
    project_id INT NOT NULL,
    name VARCHAR(255),
    description TEXT
);

CREATE TABLE IF NOT EXISTS relationships (
    id INT AUTO_INCREMENT PRIMARY KEY,
    project_id INT NOT NULL,
    name VARCHAR(255),
    description TEXT,
    cardinality VARCHAR(20)
);

CREATE TABLE IF NOT EXISTS attributes (
    id INT AUTO_INCREMENT PRIMARY KEY,
    project_id INT NOT NULL,
    entity_name VARCHAR(255),
    name VARCHAR(255),
    data_type VARCHAR(100),
    is_pk TINYINT(1) DEFAULT 0,
    is_fk TINYINT(1) DEFAULT 0
);

CREATE TABLE IF NOT EXISTS constraints (
    id INT AUTO_INCREMENT PRIMARY KEY,
    project_id INT NOT NULL,
    rule_reference VARCHAR(50),
    description TEXT,
    constraint_type VARCHAR(50)
);

-- Derived rules
CREATE TABLE IF NOT EXISTS derived_business_rules (
    id INT AUTO_INCREMENT PRIMARY KEY,
    project_id INT NOT NULL,
    rule_text TEXT,
    source VARCHAR(20) DEFAULT 'AI',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE IF NOT EXISTS derived_erac (
    id INT AUTO_INCREMENT PRIMARY KEY,
    project_id INT NOT NULL,
    derived_rule_id INT NOT NULL,
    component_type VARCHAR(30),
    component_name VARCHAR(255),
    description TEXT,
    related_entity VARCHAR(255),
    extra_info TEXT,
    FOREIGN KEY (derived_rule_id) REFERENCES derived_business_rules(id) ON DELETE CASCADE
);

-- Final ERAC
CREATE TABLE IF NOT EXISTS final_erac (
    id INT AUTO_INCREMENT PRIMARY KEY,
    project_id INT NOT NULL,
    component_type VARCHAR(30),
    component_name VARCHAR(255),
    entity_name VARCHAR(255),
    data_type VARCHAR(100),
    is_pk TINYINT(1) DEFAULT 0,
    is_fk TINYINT(1) DEFAULT 0,
    cardinality VARCHAR(20),
    description TEXT,
    constraint_type VARCHAR(50)
);
```

### 7. Launch the app

Open your browser and navigate to:

```
http://localhost/db-design-assistant/index.php
```

If Apache is running on port 8080 (MAMP default):

```
http://localhost:8888/db-design-assistant/index.php
```

---

## 🔄 Workflow

The app follows a **linear pipeline**. Each step is a separate PHP page:

| # | Page | Description |
| :--- | :--- | :--- |
| 1 | `index.php` | Enter your project description (domain, entities, rules, etc.) |
| 2 | `process_rules.php` | Groq extracts structured business rules from the description |
| 3 | `show_business_rules.php` | Displays the business rules in a markdown-rendered table |
| 4 | `generate_erac.php` | Groq extracts ERAC components (Entities, Relationships, Attributes, Constraints) |
| 5 | `define_tables.php` | Maps ERAC components to physical tables and columns |
| 6 | `missing_rules.php` | Groq discovers implicit business rules not explicitly stated |
| 7 | `normalization.php` | Groq explains 0NF → 1NF → 2NF → 3NF with sample data (2 API calls) |
| 8 | `normalization_view.php` | Displays the normalization result with collapsible sections |
| 9 | `erac_review.php` | Interactive UI to review and confirm base + derived ERAC components |
| 10 | `erac_finalize.php` | Saves the confirmed ERAC components to `final_erac` |
| 11 | `final_erac_view.php` | Displays the final ERAC grouped by type |
| 12 | `er_diagram.php` | Generates a Mermaid ER diagram from the final ERAC |
| 13 | `sql_generation.php` | Groq generates the complete SQL schema |
| 14 | `sql_generation_view.php` | Displays the generated SQL with syntax highlighting |

Each step stores its output in the database or session, so you can revisit previous steps.

---

## 📁 Project Structure

```
database_design_assistant/
├── index.php                      # Entry form
├── config.php                     # DB + API keys (gitignored)
├── process_rules.php              # Business rules via Groq
├── show_business_rules.php        # Rules display (markdown → HTML)
├── generate_erac.php              # ERAC generation via Groq
├── define_tables.php              # Table definitions
├── missing_rules.php              # Implicit rules detection via Groq
├── normalization.php              # Normalization via Groq (2-step)
├── normalization_view.php         # Normalization display
├── erac_review.php                # ERAC selection UI
├── erac_finalize.php              # Save confirmed ERAC
├── final_erac_view.php            # Final ERAC display
├── er_diagram.php                 # Mermaid ER diagram
├── sql_generation.php             # SQL via Groq
├── sql_generation_view.php        # SQL display with highlight.js
├── .gitignore
└── README.md
```

---

## 🧠 How It Works

### Business Rules Extraction

The user fills out a form with fields like **Domain**, **Primary Entity**, **Constraint/Rule**, etc. This is sent to `process_rules.php`, which builds a prompt and calls Groq:

```php
$url   = "https://api.groq.com/openai/v1/chat/completions";
$model = "openai/gpt-oss-120b";

$data = [
    "model" => $model,
    "messages" => [
        ["role" => "system", "content" => "You are a database design assistant."],
        ["role" => "user",   "content" => $prompt]
    ],
    "temperature" => 0.3
];

$curl = curl_init($url);
curl_setopt_array($curl, [
    CURLOPT_POST           => true,
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_HTTPHEADER     => [
        "Content-Type: application/json",
        "Authorization: Bearer " . $api_key3
    ],
    CURLOPT_POSTFIELDS     => json_encode($data)
]);

$response = curl_exec($curl);
$result   = json_decode($response, true);
$rules    = $result["choices"][0]["message"]["content"];
```

The response is a Markdown table which is then converted to HTML by a custom parser in `show_business_rules.php`.

### ERAC Generation

`generate_erac.php` sends the business rules to Groq with a strict JSON schema:

```json
{
  "entities": [...],
  "relationships": [...],
  "attributes": [...],
  "constraints": [...]
}
```

The response is parsed, validated, and inserted into the `entities`, `relationships`, `attributes`, and `constraints` tables.

### Normalization (Two-Step)

Because Groq's free tier has an **8,000 TPM** limit, the normalization prompt is split into two API calls:

1. **0NF + 1NF** — shows repeating groups and their removal
2. **2NF + 3NF** — shows partial and transitive dependency removal

Between the two calls, a `sleep(65)` is inserted to respect the rate limit. The two JSON responses are merged and sorted by normal form.

### ER Diagram

`er_diagram.php` builds a Mermaid `erDiagram` string from the `final_erac` table:

```php
$mermaid = "erDiagram\n";

foreach ($entitySet as $entity => $_) {
    $mermaid .= "    $entity {\n";
    foreach ($attrMap[$entity] as $attr) {
        $type = preg_replace('/[^a-zA-Z0-9]/', '', $attr['data_type']);
        $name = preg_replace('/[^a-zA-Z0-9_]/', '_', $attr['name']);
        $flags = [];
        if ($attr['is_pk']) $flags[] = "PK";
        if ($attr['is_fk']) $flags[] = "FK";
        $mermaid .= "        $type $name" . ($flags ? " " . implode(",", $flags) : "") . "\n";
    }
    $mermaid .= "    }\n";
}
```

The string is rendered client-side by Mermaid.js.

### SQL Generation

`sql_generation.php` sends the locked ERAC schema to Groq and asks for:

- `CREATE TABLE` statements with PK/FK constraints
- `ALTER TABLE` statements
- At least one `TRIGGER`, one `VIEW`, one `ROLE`
- At least 3 sample `SELECT` queries

The result is stored in `$_SESSION["sql_generation_result"]` and displayed by `sql_generation_view.php` with **highlight.js** syntax highlighting.

---

## ⚡ Groq API Notes

### Rate Limits

The free tier of Groq enforces an **8,000 tokens per minute (TPM)** limit for `openai/gpt-oss-120b`. Large prompts (like the full normalization) will exceed this and return:

```json
{"error":{"message":"Rate limit reached...","code":"rate_limit_exceeded"}}
```

**Solution:** Insert `sleep(65)` between successive API calls, or upgrade to Groq's Dev Tier.

### Structured Output

The `openai/gpt-oss-120b` model on Groq **does not support** `response_format: json_object`. Using it returns:

```json
{"error":{"message":"Failed to validate JSON...","code":"json_validate_failed"}}
```

**Solution:** Remove `response_format` from the payload and instead instruct the model in the prompt:

```
You MUST respond in JSON format. The output must be valid JSON only.
```

### Model Selection

| Model | Speed | Quality | TPM Limit |
| :--- | :--- | :--- | :--- |
| `openai/gpt-oss-120b` | Medium | High | 8,000 |
| `openai/gpt-oss-20b` | Fast | Medium | Higher |
| `llama-3.1-8b-instant` | Very fast | Basic | Higher |

For most tasks, `openai/gpt-oss-120b` provides the best balance.

### Markdown Fences

Groq sometimes wraps SQL output in Markdown fences:

```sql
CREATE TABLE ...
```

To strip them in PHP:

```php
$outputText = preg_replace('/^```sql\s*/i', '', $outputText);
$outputText = preg_replace('/^```\s*/', '', $outputText);
$outputText = preg_replace('/```\s*$/', '', $outputText);
$outputText = trim($outputText);
```

---

## 🐛 Troubleshooting

### "AI OUTPUT EMPTY"

**Cause:** The API returned a response but the expected field was missing.

**Fix:** Check which API format you're using. Groq uses **Chat Completions** (`choices[0].message.content`), not OpenAI's **Responses API** (`output[0].content[0].text`).

```php
// ✅ Correct for Groq
$outputText = $result["choices"][0]["message"]["content"];

// ❌ Wrong (OpenAI Responses API)
$outputText = $result["output"][0]["content"][0]["text"];
```

### "Cannot modify header information - headers already sent"

**Cause:** You echoed something before calling `header("Location: ...")`.

**Fix:** Remove all `echo` / `print` statements before `header()`, or wrap the page in `ob_start()` at the very top.

### "mysqli_stmt::bind_param(): Argument #N cannot be passed by reference"

**Cause:** You passed `null` or an expression directly to `bind_param()`.

**Fix:** Assign to a variable first:

```php
// ❌ Wrong
$stmt->bind_param("sss", $a, $b, null);

// ✅ Correct
$relatedEntity = "";
$stmt->bind_param("sss", $a, $b, $relatedEntity);
```

### "Unknown column 'X' in 'field list'"

**Cause:** The SQL query references a column that doesn't exist in the table.

**Fix:** Check the table schema in phpMyAdmin and either add the missing column or fix the query:

```sql
ALTER TABLE table_name ADD COLUMN new_column VARCHAR(255);
```

### "Rate limit reached for model..."

**Cause:** You exceeded the TPM limit.

**Fix:** Add `sleep(65)` between calls, or reduce `max_tokens`, or upgrade Groq tier.

### ER Diagram Not Rendering

**Cause:** `htmlspecialchars($mermaid)` escapes `{}` and `\n`, breaking Mermaid.

**Fix:** Output the Mermaid string **raw**, without escaping:

```php
// ✅ Correct
<div class="mermaid">
<?= $mermaid ?>
</div>

// ❌ Wrong
<div class="mermaid">
<?= htmlspecialchars($mermaid) ?>
</div>
```

### "require_once(vendor/autoload.php): Failed to open stream"

**Cause:** The project references Composer's autoloader but Composer isn't installed.

**Fix:** Either run `composer install` in the project root, or remove the `require_once "vendor/autoload.php";` line if you don't use any Composer packages.

---

## 🔐 Security

- **Never commit `config.php`** — it contains your Groq API key. It is already listed in `.gitignore`.
- **Revoke leaked keys immediately** at [console.groq.com/keys](https://console.groq.com/keys).
- **Use prepared statements** for all database queries (`mysqli::prepare` + `bind_param`).
- **Validate all user input** before passing it to the LLM or the database.
- **Sanitize AI output** with `htmlspecialchars()` before rendering it to the browser.
- **Enable HTTPS** in production to protect API keys in transit.

---

## 🤝 Contributing

Contributions, issues, and feature requests are welcome.

1. Fork the repository
2. Create your feature branch (`git checkout -b feature/AmazingFeature`)
3. Commit your changes (`git commit -m 'Add some AmazingFeature'`)
4. Push to the branch (`git push origin feature/AmazingFeature`)
5. Open a Pull Request

---

## 📄 License

This project is open-source and available under the [MIT License](LICENSE).

---

## 👤 Author

**Turgay Bozoğlu**

- GitHub: [@TurgayBU](https://github.com/TurgayBU)
- Project: [database_design_assistant](https://github.com/TurgayBU/database_design_assistant)

---

⭐ If this project helped you, consider giving it a star!