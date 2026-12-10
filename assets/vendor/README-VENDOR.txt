LOCAL OFFLINE VENDOR ASSETS (OPTIONAL)
======================================
This application is designed to work 100% offline out-of-the-box using the built-in
responsive CSS framework (assets/css/style.css) and Canvas chart renderer (assets/js/app.js).

If you also want to host the full official Bootstrap 5, Bootstrap Icons, and Chart.js
bundles locally without internet access, download and place them in these exact paths:

1. assets/vendor/bootstrap/css/bootstrap.min.css
2. assets/vendor/bootstrap/js/bootstrap.bundle.min.js
3. assets/vendor/bootstrap-icons/bootstrap-icons.min.css
4. assets/vendor/chartjs/chart.umd.min.js

includes/header.php and includes/footer.php automatically detect these local files first,
and seamlessly fall back to built-in offline styles/charts if they are not present.
