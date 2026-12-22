
<?php

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $name = htmlspecialchars(trim($_POST["name"] ?? ""));
    $email = filter_var($_POST["email"] ?? "", FILTER_VALIDATE_EMAIL);
    $message = htmlspecialchars(trim($_POST["message"] ?? ""));

    if ($name && $email && $message) {
        echo "<h2>Thank you, $name!</h2>";
        echo "<p>Your message has been received.</p>";
    } else {
        echo "Please enter valid details.";
    }

} else {
    header("Location: index.php");
    exit;
}

?>
