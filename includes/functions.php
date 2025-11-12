<?php
require_once __DIR__ . '/../config/database.php';

class Functions {
    private $db;
    public $conn;

    public function __construct() {
        $this->db = new Database();
        $this->conn = $this->db->getConnection();
    }

    // Attendance functions
    public function checkIn($user_id, $location = null, $selfie = null) {
        $query = "INSERT INTO attendance (user_id, check_in, location, selfie_image, date) 
                  VALUES (:user_id, NOW(), :location, :selfie, CURDATE())";
        $stmt = $this->conn->prepare($query);
        return $stmt->execute([
            ':user_id' => $user_id,
            ':location' => $location,
            ':selfie' => $selfie
        ]);
    }

    public function checkOut($user_id) {
        $query = "UPDATE attendance SET check_out = NOW() 
                  WHERE user_id = :user_id AND date = CURDATE() AND check_out IS NULL";
        $stmt = $this->conn->prepare($query);
        return $stmt->execute([':user_id' => $user_id]);
    }

    public function getTodayAttendance($user_id) {
        $query = "SELECT * FROM attendance WHERE user_id = :user_id AND date = CURDATE()";
        $stmt = $this->conn->prepare($query);
        $stmt->execute([':user_id' => $user_id]);
        return $stmt->fetch(PDO::FETCH_ASSOC);
    }

    // Interaction functions
    public function addInteraction($data) {
        $query = "INSERT INTO interactions (user_id, client_name, contact_number, type, location, notes, requirements, image, follow_up_date) 
                  VALUES (:user_id, :client_name, :contact, :type, :location, :notes, :requirements, :image, :follow_up)";
        $stmt = $this->conn->prepare($query);
        return $stmt->execute($data);
    }

    public function getInteractionById($interaction_id, $user_id) {
        $query = "SELECT * FROM interactions WHERE id = :id AND user_id = :user_id LIMIT 1";
        $stmt = $this->conn->prepare($query);
        $stmt->execute([':id' => $interaction_id, ':user_id' => $user_id]);
        return $stmt->fetch(PDO::FETCH_ASSOC);
    }

    public function getInteractionComments($interaction_id) {
        $query = "SELECT ic.*, u.name AS user_name 
                  FROM interaction_comments ic 
                  JOIN users u ON ic.user_id = u.id 
                  WHERE ic.interaction_id = :interaction_id 
                  ORDER BY ic.created_at DESC";
        $stmt = $this->conn->prepare($query);
        $stmt->execute([':interaction_id' => $interaction_id]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function getUserInteractions($user_id) {
        $query = "SELECT * FROM interactions WHERE user_id = :user_id ORDER BY created_at DESC";
        $stmt = $this->conn->prepare($query);
        $stmt->execute([':user_id' => $user_id]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function getAllInteractions() {
        $query = "SELECT i.*, u.name as salesperson_name 
                  FROM interactions i 
                  JOIN users u ON i.user_id = u.id 
                  ORDER BY i.created_at DESC";
        $stmt = $this->conn->prepare($query);
        $stmt->execute();
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    // Stats functions
    public function getTodayStats($user_id) {
        $query = "SELECT 
                    SUM(CASE WHEN type = 'visit' THEN 1 ELSE 0 END) as visits,
                    SUM(CASE WHEN type = 'call' THEN 1 ELSE 0 END) as calls
                  FROM interactions 
                  WHERE user_id = :user_id AND DATE(created_at) = CURDATE()";
        $stmt = $this->conn->prepare($query);
        $stmt->execute([':user_id' => $user_id]);
        return $stmt->fetch(PDO::FETCH_ASSOC);
    }

    public function getWeeklyStats($user_id) {
        $query = "SELECT 
                    DATE(created_at) as date,
                    SUM(CASE WHEN type = 'visit' THEN 1 ELSE 0 END) as visits,
                    SUM(CASE WHEN type = 'call' THEN 1 ELSE 0 END) as calls
                  FROM interactions 
                  WHERE user_id = :user_id AND created_at >= DATE_SUB(CURDATE(), INTERVAL 7 DAY)
                  GROUP BY DATE(created_at)
                  ORDER BY date DESC";
        $stmt = $this->conn->prepare($query);
        $stmt->execute([':user_id' => $user_id]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }
}

$functions = new Functions();
?>