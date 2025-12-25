<!DOCTYPE html>
<html lang="tr">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Business Rules Form</title>
<style>
    body {
        font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
        background-color: #f4f6f8;
        display: flex;
        justify-content: center;
        align-items: center;
        min-height: 100vh;
        margin: 0;
    }

    form {
        background-color: #ffffff;
        padding: 30px 40px;
        border-radius: 12px;
        box-shadow: 0 4px 15px rgba(0,0,0,0.1);
        width: 100%;
        max-width: 600px;
    }

    form h2 {
        text-align: center;
        margin-bottom: 25px;
        color: #333;
    }

    label {
        display: block;
        font-weight: 600;
        margin-bottom: 6px;
        color: #555;
    }

    textarea {
        width: 100%;
        min-height: 60px;
        padding: 10px;
        border: 1px solid #ccc;
        border-radius: 8px;
        margin-bottom: 20px;
        resize: vertical;
        font-size: 14px;
        transition: border-color 0.3s;
    }

    textarea:focus {
        border-color: #007BFF;
        outline: none;
    }

    button {
        width: 100%;
        padding: 12px;
        background-color: #007BFF;
        border: none;
        border-radius: 8px;
        color: #fff;
        font-size: 16px;
        cursor: pointer;
        transition: background-color 0.3s;
    }

    button:hover {
        background-color: #0056b3;
    }
</style>
</head>
<body>

<form method="POST" action="process_rules.php">
    <h2>Business Rules Generator</h2>

    <label for="domain">Domain:</label>
    <textarea id="domain" name="domain" placeholder="Enter domain information..."></textarea>

    <label for="primary">Primary Entity:</label>
    <textarea id="primary" name="primary" placeholder="Enter the primary entity..."></textarea>

    <label for="rule">Constraint / Rule:</label>
    <textarea id="rule" name="rule" placeholder="Enter constraint or rule..."></textarea>

    <label for="advanced">Advanced Feature:</label>
    <textarea id="advanced" name="advanced" placeholder="Specify any advanced features..."></textarea>

    <label for="security">Security / Access Control:</label>
    <textarea id="security" name="security" placeholder="Enter security or access rules..."></textarea>

    <label for="reporting">Reporting Requirement:</label>
    <textarea id="reporting" name="reporting" placeholder="Enter reporting requirements..."></textarea>

    <label for="tasks">Common Tasks:</label>
    <textarea id="tasks" name="tasks" placeholder="List common tasks..."></textarea>

    <button type="submit">Generate Business Rules</button>
</form>

</body>
</html>
