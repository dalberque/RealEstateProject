<?php
// mortgage_calculator.php - Simple Mortgage Calculator utility
require_once 'config.php';
require_once 'functions.php';

// No authentication required for a utility page
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Mortgage Calculator</title>
    <!-- Bootstrap CSS -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css" rel="stylesheet">
    <style>
        body {
            background-color: #e3f2fd;
        }

        .card {
            border: none;
            border-radius: 15px;
            box-shadow: 0 10px 25px rgba(0, 0, 0, 0.1);
        }

        .result-box {
            background-color: #1e3a8a;
            color: white;
            padding: 1.5rem;
            border-radius: 12px;
            margin-top: 1.5rem;
            text-align: center;
        }

        .result-box h4 {
            font-weight: 300;
            opacity: 0.8;
            margin-bottom: 0.5rem;
        }

        .result-box .amount {
            font-size: 2.5rem;
            font-weight: bold;
        }
    </style>
</head>

<body>
    <?php // include 'includes/header.php'; 
    ?>

    <div class="container mt-5 mb-5">
        <div class="row justify-content-center">
            <div class="col-lg-7 col-md-9">
                <div class="card p-4">
                    <h2 class="text-center text-primary mb-4 fw-bold">
                        <i class="fas fa-calculator me-2"></i> Mortgage Calculator
                    </h2>
                    <form id="mortgageForm">
                        <div class="mb-3">
                            <label for="price" class="form-label">Property Price ($)</label>
                            <input type="number" class="form-control" id="price" value="300000" min="1" required>
                        </div>
                        <div class="mb-3">
                            <label for="downPayment" class="form-label">Down Payment ($)</label>
                            <input type="number" class="form-control" id="downPayment" value="60000" min="0" required>
                        </div>
                        <div class="mb-3">
                            <label for="interestRate" class="form-label">Annual Interest Rate (%)</label>
                            <input type="number" class="form-control" id="interestRate" value="4.5" step="0.01" min="0.01" required>
                        </div>
                        <div class="mb-3">
                            <label for="loanTerm" class="form-label">Loan Term (Years)</label>
                            <input type="number" class="form-control" id="loanTerm" value="30" min="1" max="50" required>
                        </div>
                        <button type="submit" class="btn btn-primary w-100 btn-lg mt-3">Calculate Payment</button>
                    </form>

                    <div class="result-box" id="resultBox">
                        <h4>Monthly Payment Estimate</h4>
                        <div class="amount" id="monthlyPayment">...</div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Bootstrap JS Bundle -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        document.getElementById('mortgageForm').addEventListener('submit', function(e) {
            e.preventDefault();

            // 1. Get input values
            const P = parseFloat(document.getElementById('price').value) - parseFloat(document.getElementById('downPayment').value); // Principal
            const R_annual = parseFloat(document.getElementById('interestRate').value) / 100; // Annual Rate
            const L_years = parseInt(document.getElementById('loanTerm').value); // Loan Term in Years

            // 2. Perform validation
            if (isNaN(P) || P <= 0 || isNaN(R_annual) || isNaN(L_years) || L_years <= 0) {
                document.getElementById('monthlyPayment').textContent = 'Please enter valid values.';
                return;
            }

            // 3. Calculation
            const R_monthly = R_annual / 12; // Monthly Rate
            const N = L_years * 12; // Total number of payments (months)

            let M; // Monthly Payment

            if (R_monthly === 0) {
                // Simple principal division if rate is 0 (though rate should be > 0 in reality)
                M = P / N;
            } else {
                // M = P [ i(1 + i)^n ] / [ (1 + i)^n – 1]
                M = P * (R_monthly * Math.pow((1 + R_monthly), N)) / (Math.pow((1 + R_monthly), N) - 1);
            }

            // 4. Display result
            const formattedPayment = new Intl.NumberFormat('en-US', {
                style: 'currency',
                currency: 'USD',
                minimumFractionDigits: 2,
                maximumFractionDigits: 2
            }).format(M);

            document.getElementById('monthlyPayment').textContent = formattedPayment;
        });

        // Initialize with a calculation on load
        document.addEventListener('DOMContentLoaded', () => {
            document.getElementById('mortgageForm').dispatchEvent(new Event('submit'));
        });
    </script>
</body>

</html>