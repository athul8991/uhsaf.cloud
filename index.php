
<?php
$siteName = "My PHP Website";
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo $siteName; ?></title>
    <link rel="stylesheet" href="style.css">
</head>
<body>

<header>
    <div class="container navbar">
        <h2>My Website</h2>
        <nav>
            <a href="#home">Home</a>
            <a href="#about">About</a>
            <a href="#services">Services</a>
            <a href="#contact">Contact</a>
        </nav>
    </div>
</header>

<section class="hero" id="home">
    <div class="container">
        <h1>Welcome to My Website</h1>
        <p>A simple website built using PHP, HTML and CSS.</p>
        <a href="#about" class="btn">Explore More</a>
    </div>
</section>

<section class="section" id="about">
    <div class="container">
        <h2>About Us</h2>
        <p>We provide quality services and solutions to our customers.</p>
    </div>
</section>

<section class="section services" id="services">
    <div class="container">
        <h2>Our Services</h2>

        <div class="cards">
            <div class="card">
                <h3>Web Development</h3>
                <p>Modern and responsive websites.</p>
            </div>

            <div class="card">
                <h3>PHP Development</h3>
                <p>Dynamic websites using PHP.</p>
            </div>

            <div class="card">
                <h3>Support</h3>
                <p>Technical support and maintenance.</p>
            </div>
        </div>
    </div>
</section>

<section class="section" id="contact">
    <div class="container">
        <h2>Contact Us</h2>

        <form action="contact.php" method="POST">
            <input type="text" name="name"
                   placeholder="Your Name" required>

            <input type="email" name="email"
                   placeholder="Your Email" required>

            <textarea name="message"
                      placeholder="Your Message" required></textarea>

            <button type="submit" class="btn">Send Message</button>
        </form>
    </div>
</section>

<footer>
    <p>&copy; <?php echo date("Y"); ?> My Website. All rights reserved.</p>
</footer>

</body>
</html>
