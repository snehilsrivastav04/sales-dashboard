<?php
require_once 'includes/auth.php';

if ($auth->isLoggedIn()) {
    header('Location: dashboard.php');
    exit;
}

$error = '';
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $email = $_POST['email'];
    $password = $_POST['password'];
    
    if ($auth->login($email, $password)) {
        header('Location: dashboard.php');
        exit;
    } else {
        $error = 'Invalid email or password';
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login - Sales Activity Tracker</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <style>
        @import url('https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500&display=swap');
        
        body {
            font-family: 'Inter', sans-serif;
        }
        
        .fade-in {
            animation: fadeIn 0.8s ease-out;
        }
        
        @keyframes fadeIn {
            from {
                opacity: 0;
                transform: translateY(20px);
            }
            to {
                opacity: 1;
                transform: translateY(0);
            }
        }
        
        .input-field {
            transition: all 0.3s ease;
        }
        
        .input-field:focus {
            transform: translateY(-2px);
        }
        
        .btn-primary {
            transition: all 0.4s cubic-bezier(0.4, 0, 0.2, 1);
            position: relative;
            overflow: hidden;
        }
        
        .btn-primary::before {
            content: '';
            position: absolute;
            top: 0;
            left: -100%;
            width: 100%;
            height: 100%;
            background: linear-gradient(90deg, transparent, rgba(255,255,255,0.2), transparent);
            transition: left 0.5s;
        }
        
        .btn-primary:hover::before {
            left: 100%;
        }
        
        .btn-primary:hover {
            transform: translateY(-2px);
            box-shadow: 0 8px 16px rgba(30, 58, 138, 0.3);
        }
        
        .demo-btn {
            transition: all 0.3s ease;
            opacity: 0;
            animation: fadeInDelay 0.5s ease-out 0.6s forwards;
        }
        
        @keyframes fadeInDelay {
            to {
                opacity: 1;
            }
        }
        
        .demo-btn:hover {
            transform: translateY(-1px);
        }
        
        .divider {
            height: 1px;
            background: linear-gradient(to right, transparent, #e5e7eb, transparent);
            margin: 2rem 0;
        }
        
        .error-message {
            animation: shake 0.5s ease;
        }
        
        @keyframes shake {
            0%, 100% { transform: translateX(0); }
            25% { transform: translateX(-5px); }
            75% { transform: translateX(5px); }
        }
        
        .link-hover {
            position: relative;
            transition: color 0.3s ease;
        }
        
        .link-hover::after {
            content: '';
            position: absolute;
            width: 0;
            height: 1px;
            bottom: -2px;
            left: 0;
            background-color: #1e3a8a;
            transition: width 0.3s ease;
        }
        
        .link-hover:hover::after {
            width: 100%;
        }
    </style>
</head>
<body class="bg-white min-h-screen flex items-center justify-center p-6">
    <div class="w-full max-w-md fade-in">
        <!-- Header -->
        <div class="text-center mb-16">
            <h1 class="text-4xl font-light text-gray-900 tracking-tight mb-3">
                Sales Activity Tracker
            </h1>
            <p class="text-gray-500 font-light text-lg">
                Track visits and calls efficiently
            </p>
        </div>
        
        <!-- Error Message -->
        <?php if ($error): ?>
        <div class="error-message bg-red-50 border-l-4 border-red-600 text-red-800 px-6 py-4 rounded mb-8">
            <p class="font-light"><?php echo htmlspecialchars($error); ?></p>
        </div>
        <?php endif; ?>
        
        <!-- Login Form -->
        <form method="POST" class="space-y-8">
            <!-- Email Field -->
            <div>
                <label for="email" class="block text-sm font-light text-gray-700 mb-3 tracking-wide">
                    EMAIL ADDRESS
                </label>
                <input 
                    type="email" 
                    id="email" 
                    name="email" 
                    class="input-field w-full px-0 py-3 border-0 border-b-2 border-gray-200 focus:border-blue-900 focus:ring-0 focus:outline-none text-gray-900 font-light text-lg placeholder-gray-400" 
                    placeholder="Enter your email"
                    required
                >
            </div>
            
            <!-- Password Field -->
            <div>
                <label for="password" class="block text-sm font-light text-gray-700 mb-3 tracking-wide">
                    PASSWORD
                </label>
                <input 
                    type="password" 
                    id="password" 
                    name="password" 
                    class="input-field w-full px-0 py-3 border-0 border-b-2 border-gray-200 focus:border-blue-900 focus:ring-0 focus:outline-none text-gray-900 font-light text-lg placeholder-gray-400" 
                    placeholder="Enter your password"
                    required
                >
            </div>
            
            <!-- Options Row -->
            <div class="flex items-center justify-between pt-2">
                <div class="flex items-center">
                    <input 
                        type="checkbox" 
                        id="remember" 
                        name="remember" 
                        class="h-4 w-4 text-blue-900 focus:ring-blue-900 border-gray-300 rounded"
                    >
                    <label for="remember" class="ml-3 text-sm text-gray-600 font-light">
                        Remember me
                    </label>
                </div>
                <a href="#" class="text-sm text-gray-600 hover:text-blue-900 font-light link-hover">
                    Forgot password?
                </a>
            </div>
            
            <!-- Submit Button -->
            <button 
                type="submit" 
                class="btn-primary w-full bg-blue-900 text-white py-4 px-6 rounded font-light text-lg tracking-wide hover:bg-blue-950 mt-10"
            >
                Sign In
            </button>
        </form>
        
        <!-- Divider -->
        <div class="divider"></div>
        
        <!-- Demo Accounts -->
        <div class="text-center">
            <p class="text-xs font-light text-gray-500 tracking-widest uppercase mb-6">
                Demo Accounts
            </p>
            <div class="flex justify-center space-x-6">
                <button 
                    type="button" 
                    onclick="setDemo('sales')" 
                    class="demo-btn text-sm text-gray-700 hover:text-blue-900 font-light px-6 py-2 border border-gray-200 rounded hover:border-blue-900"
                >
                    Salesperson
                </button>
                <button 
                    type="button" 
                    onclick="setDemo('admin')" 
                    class="demo-btn text-sm text-gray-700 hover:text-blue-900 font-light px-6 py-2 border border-gray-200 rounded hover:border-blue-900"
                >
                    Administrator
                </button>
            </div>
        </div>
    </div>

    <script>
        function setDemo(role) {
            if (role === 'sales') {
                document.getElementById('email').value = 'john@sales.com';
                document.getElementById('password').value = 'password';
            } else {
                document.getElementById('email').value = 'admin@tracker.com';
                document.getElementById('password').value = 'password';
            }
            
            // Add subtle focus animation
            document.getElementById('email').focus();
            setTimeout(() => document.getElementById('password').focus(), 200);
        }
    </script>
</body>
</html>