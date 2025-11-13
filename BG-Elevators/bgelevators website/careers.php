<?php
include('database.inc.php');

session_start();
header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Methods: POST, GET, OPTIONS");
header("Access-Control-Allow-Headers: Content-Type, Authorization");
header('Content-Type: application/json');

$response = [
    'status' => 'error',
    'message' => '',
];

if ($_SERVER['REQUEST_METHOD'] == 'OPTIONS') {
    http_response_code(200);
    exit();
} elseif ($_SERVER['REQUEST_METHOD'] == 'POST') {
        echo "<script>console.log(\"vankama\")</script>";

    // Updated field names to match your HTML form
    $Name = trim(mysqli_real_escape_string($con, $_POST['Name'] ?? ''));
    $Email = trim(mysqli_real_escape_string($con, $_POST['Email'] ?? ''));
    $Phonenumber = trim(mysqli_real_escape_string($con, $_POST['Phone'] ?? ''));
    $Message = trim(mysqli_real_escape_string($con, $_POST['Message'] ?? ''));

    $error_msg = "";
    $phone_err = "";
    $file_err = "";
    $uploadedFile = "";

    // Validation
    if (empty($Name)) {
        $error_msg .= '*Name is required*';
    }
    if (empty($Phonenumber)) {
        $phone_err .= '*Phone number is required*';
    }
    if (empty($Email)) {
        $error_msg .= '*Email is required*';
    }

    // Validate phone number
    $cleanedPhone = preg_replace('/[^0-9]/', '', $Phonenumber); 
    if (strlen($cleanedPhone) < 10 || strlen($cleanedPhone) > 15) {
        $phone_err .= '*Enter a valid Mobile Number*';
    } else {
        $Phonenumber = $cleanedPhone;
    }

    // Validate email
    $email_exp = '/^[A-Za-z0-9._%-]+@[A-Za-z0-9.-]+\.[A-Za-z]{2,4}$/';
    if (!preg_match($email_exp, $Email)) {
        $error_msg .= 'Please Enter an valid Email Address';
    } else {
        // Remove spaces from the email address
        $cleanedEmail = str_replace(' ', '', $Email);

        // Check if the cleaned email address is valid
        if (!filter_var($cleanedEmail, FILTER_VALIDATE_EMAIL)) {
            $error_msg .= 'You entered an invalid email<br/>';
        } else {
            // Use the cleaned email address
            $Email = $cleanedEmail;
        }
    }

    // Handle file upload (Resume)
    if (isset($_FILES['Resume']) && $_FILES['Resume']['error'] == UPLOAD_ERR_OK) {
        $allowedTypes = ['application/pdf', 'application/msword', 'application/vnd.openxmlformats-officedocument.wordprocessingml.document'];
        $maxFileSize = 5 * 1024 * 1024; // 5MB
        
        $fileType = $_FILES['Resume']['type'];
        $fileSize = $_FILES['Resume']['size'];
        $fileName = $_FILES['Resume']['name'];
        
        // Validate file type
        if (!in_array($fileType, $allowedTypes)) {
            $file_err .= '*Please upload only PDF or DOC/DOCX files*';
        }
        
        // Validate file size
        if ($fileSize > $maxFileSize) {
            $file_err .= '*File size should not exceed 5MB*';
        }
        
        if (empty($file_err)) {
            // Create upload directory if it doesn't exist
            $uploadDir = 'uploads/resumes/';
            if (!is_dir($uploadDir)) {
                mkdir($uploadDir, 0755, true);
            }
            
            // Generate unique filename
            $fileExtension = pathinfo($fileName, PATHINFO_EXTENSION);
            $uniqueFileName = $Name . '_' . date('Y-m-d_H-i-s') . '_' . uniqid() . '.' . $fileExtension;
            $uploadPath = $uploadDir . $uniqueFileName;
            
            // Move uploaded file
            if (move_uploaded_file($_FILES['Resume']['tmp_name'], $uploadPath)) {
                $uploadedFile = $uploadPath;
            } else {
                $file_err .= '*Failed to upload resume. Please try again.*';
            }
        }
    } else {
        $file_err .= '*Resume is required*';
    }

    if (empty($error_msg) && empty($phone_err) && empty($file_err)) {
        
        // Updated database query to include resume path
        $query = "INSERT INTO bgelevators_careers (Name, PhoneNumber, Email, Message, ResumePath) 
                  VALUES ('$Name', '$Phonenumber', '$Email', '$Message', '$uploadedFile')";
        
        if (mysqli_query($con, $query)) {
            mysqli_close($con);

            // Prepare email content for admin
            $adminHtml = "
                <h2>New Career Application Received</h2>
                <p><strong>Name:</strong> $Name</p>
                <p><strong>Phone Number:</strong> $Phonenumber</p>
                <p><strong>Email:</strong> $Email</p>
                <p><strong>Message:</strong> $Message</p>
                <p><strong>Resume:</strong> Attached</p>
            ";

            // Prepare welcome email content for submitter
            $welcomeHtml = "
                <html>
                <head>
                    <style>
                        body { font-family: Arial, sans-serif; line-height: 1.6; color: #333; }
                        .header { background-color: #f4f4f4; padding: 20px; text-align: center; }
                        .content { padding: 20px; }
                        .footer { background-color: #f4f4f4; padding: 10px; text-align: center; font-size: 12px; }
                    </style>
                </head>
                <body>
                    <div class='header'>
                        <h1>Welcome to BG Elevators!</h1>
                    </div>
                    <div class='content'>
                        <p>Dear $Name,</p>
                        <p>Thank you for your interest in joining our team at BG Elevators. We have successfully received your application with the following details:</p>
                        <ul>
                            <li><strong>Name:</strong> $Name</li>
                            <li><strong>Email:</strong> $Email</li>
                            <li><strong>Phone:</strong> $Phonenumber</li>
                        </ul>
                        <p>Our HR team will review your application and get back to you within 3-5 business days.</p>
                        <p>If you have any questions in the meantime, please feel free to contact us.</p>
                        <p>Best regards,<br>
                        HR Team<br>
                        BG Elevators</p>
                    </div>
                    <div class='footer'>
                        <p>&copy; 2025 BG Elevators. All rights reserved.</p>
                    </div>
                </body>
                </html>
            ";

            $emailsSent = true;

            // Send email to admin with resume attachment
            $to_admin = 'marketing@bgelevators.com';
            $subject_admin = 'New Career Application - ' . $Name;
            
            // Create boundary for multipart email
            $boundary = md5(time());
            
            $headers_admin = "MIME-Version: 1.0" . "\r\n";
            $headers_admin .= "Content-Type: multipart/mixed; boundary=\"$boundary\"" . "\r\n";
            $headers_admin .= 'From: marketing@bgelevators.com' . "\r\n";
            $headers_admin .= 'Reply-To: ' . $Email . "\r\n";
            
            // Email body with attachment
            $email_body_admin = "--$boundary\r\n";
            $email_body_admin .= "Content-Type: text/html; charset=UTF-8\r\n";
            $email_body_admin .= "Content-Transfer-Encoding: 7bit\r\n\r\n";
            $email_body_admin .= $adminHtml . "\r\n";
            
            // Add attachment
            if ($uploadedFile && file_exists($uploadedFile)) {
                $file_content = chunk_split(base64_encode(file_get_contents($uploadedFile)));
                $file_name = basename($uploadedFile);
                
                $email_body_admin .= "--$boundary\r\n";
                $email_body_admin .= "Content-Type: application/octet-stream; name=\"$file_name\"\r\n";
                $email_body_admin .= "Content-Description: $file_name\r\n";
                $email_body_admin .= "Content-Disposition: attachment; filename=\"$file_name\"\r\n";
                $email_body_admin .= "Content-Transfer-Encoding: base64\r\n\r\n";
                $email_body_admin .= $file_content . "\r\n";
            }
            
            $email_body_admin .= "--$boundary--\r\n";
            
            if (!mail($to_admin, $subject_admin, $email_body_admin, $headers_admin)) {
                $emailsSent = false;
            }

            // Send welcome email to submitter
            $to_user = $Email;
            $subject_user = 'Thank you for your application - BG Elevators';
            $headers_user = "MIME-Version: 1.0" . "\r\n";
            $headers_user .= "Content-type:text/html;charset=UTF-8" . "\r\n";
            $headers_user .= 'From: marketing@bgelevators.com' . "\r\n";
            
            if (!mail($to_user, $subject_user, $welcomeHtml, $headers_user)) {
                $emailsSent = false;
            }
            
            if ($emailsSent) {
                $response['status'] = 'success';
                $response['message'] = 'Application submitted successfully! You will receive a confirmation email shortly.';
                http_response_code(200);
            } else {
                $response['status'] = 'partial_success';
                $response['message'] = 'Application submitted but there was an issue sending emails. We will contact you soon.';
                http_response_code(200);
            }
        } else {
            // Delete uploaded file if database insert fails
            if ($uploadedFile && file_exists($uploadedFile)) {
                unlink($uploadedFile);
            }
            $response['message'] = 'Database error: ' . mysqli_error($con);
            http_response_code(500);
        }
    } else {
        $response['errors'] = [
            'name' => $error_msg, 
            'tel' => $phone_err,
            'file' => $file_err
        ];
        http_response_code(400);
    }
} else {
    $response['message'] = 'Invalid Request Method';
    http_response_code(405); 
}

echo json_encode($response);
?>