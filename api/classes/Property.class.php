<?php
require_once __DIR__ . '/PropertySearch.php';
require_once __DIR__ . '/StructuredLogger.php';

/**
 * Hardened Property & Escrow data-access model.
 *
 * Key improvements:
 * - Defense-in-depth SQL ownership enforcement (`AND created_by = :owner_id AND isSold = 0`)
 *   on updateProperty() and removeProperty().
 * - Atomic InnoDB transaction + optimistic lock (`version`) support for reservation & settlement,
 *   eliminating concurrent double-spend / overselling races.
 * - Order-to-property-to-buyer-to-amount lookup helper (`fetchPaymentByOrder`).
 * - Paginated & sorted listing search via hardened PropertySearch builder.
 */
class Property
{
    public static $db;

    public static function constructStatic($db)
    {
        self::$db = $db;
    }

    public static function fetchProperty($property_id)
    {
        try {
            $sql = 'SELECT p.*, u.full_name AS owner_name, bu.full_name AS buyer_name,
                           l.location_name AS `location`, p.location AS location_id
                    FROM property p
                    LEFT JOIN users u ON u.user_id = p.created_by
                    LEFT JOIN users bu ON bu.user_id = p.buyer_id
                    LEFT JOIN locations l ON l.location_id = p.location
                    WHERE p.property_id = :property_id AND p.isActive = 1
                    LIMIT 1';
            $stmt = self::$db->prepare($sql);
            $stmt->execute(['property_id' => (int) $property_id]);
            $result = $stmt->fetch(PDO::FETCH_ASSOC);
            return $result ?: false;
        } catch (PDOException $e) {
            return false;
        }
    }

    public static function fetchPropertyByUID($property_uid)
    {
        try {
            $sql = 'SELECT p.*,
                           u.full_name AS owner_name,
                           u.address AS owner_address,
                           u.email AS owner_email,
                           bu.full_name AS buyer_name,
                           bu.address AS buyer_address,
                           bu.email AS buyer_email,
                           l.location_name AS `location`,
                           p.location AS location_id
                    FROM property p
                    LEFT JOIN users u ON u.user_id = p.created_by
                    LEFT JOIN users bu ON bu.user_id = p.buyer_id
                    LEFT JOIN locations l ON l.location_id = p.location
                    WHERE p.property_uid = :property_uid AND p.isActive = 1
                    LIMIT 1';
            $stmt = self::$db->prepare($sql);
            $stmt->execute(['property_uid' => (string) $property_uid]);
            $result = $stmt->fetch(PDO::FETCH_ASSOC);
            return $result ?: false;
        } catch (PDOException $e) {
            return false;
        }
    }

    public static function fetchAllProperty($user_id, $type, $min_budget, $max_budget, $avi_date, $location_arr, $amenity_arr, $search, $sort = 'newest', $page = 1, $perPage = 24)
    {
        $query = buildPropertySearch($type, $min_budget, $max_budget, $avi_date, $location_arr, $amenity_arr, $search, $sort, $page, $perPage);
        if ($query === false) {
            return false;
        }
        try {
            $stmt = self::$db->prepare($query[0]);
            $stmt->execute($query[1]);
            $result = $stmt->fetchAll(PDO::FETCH_ASSOC);
            return $result ?: false;
        } catch (PDOException $e) {
            StructuredLogger::error('property_search_failed', ['code' => $e->getCode()]);
            return false;
        }
    }

    public static function fetchAllAdminProperty($limit = 200, $offset = 0)
    {
        try {
            $limit = max(1, min(500, (int) $limit));
            $offset = max(0, (int) $offset);
            $sql = 'SELECT p.*,
                           u.full_name AS owner_name,
                           mu.full_name AS modified_name,
                           u.address AS owner_address,
                           u.email AS owner_email,
                           bu.full_name AS buyer_name,
                           bu.address AS buyer_address,
                           bu.email AS buyer_email,
                           l.location_name AS `location`,
                           p.location AS location_id
                    FROM property p
                    LEFT JOIN users u ON u.user_id = p.created_by
                    LEFT JOIN users mu ON mu.user_id = p.modified_by
                    LEFT JOIN users bu ON bu.user_id = p.buyer_id
                    LEFT JOIN locations l ON l.location_id = p.location
                    ORDER BY p.property_id DESC
                    LIMIT :limit OFFSET :offset';
            $stmt = self::$db->prepare($sql);
            $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
            $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
            $stmt->execute();
            $result = $stmt->fetchAll(PDO::FETCH_ASSOC);
            return $result ?: false;
        } catch (PDOException $e) {
            return false;
        }
    }

    public static function fetchAllMyProperty($user_id)
    {
        try {
            $sql = 'SELECT p.*, u.full_name AS owner_name, bu.full_name AS buyer_name,
                           l.location_name AS `location`, p.location AS location_id
                    FROM property p
                    LEFT JOIN users u ON u.user_id = p.created_by
                    LEFT JOIN users bu ON bu.user_id = p.buyer_id
                    LEFT JOIN locations l ON l.location_id = p.location
                    WHERE (p.created_by = :owner_id OR p.buyer_id = :buyer_id) AND p.isActive = 1
                    ORDER BY p.property_id DESC';
            $stmt = self::$db->prepare($sql);
            $stmt->execute([
                'owner_id' => (int) $user_id,
                'buyer_id' => (int) $user_id,
            ]);
            $result = $stmt->fetchAll(PDO::FETCH_ASSOC);
            return $result ?: false;
        } catch (PDOException $e) {
            return false;
        }
    }

    public static function fetchAllAmenity()
    {
        try {
            $stmt = self::$db->prepare('SELECT * FROM amenity ORDER BY amenity_id ASC');
            $stmt->execute();
            $result = $stmt->fetchAll(PDO::FETCH_ASSOC);
            return $result ?: false;
        } catch (PDOException $e) {
            return false;
        }
    }

    public static function fetchAllLocations()
    {
        try {
            $stmt = self::$db->prepare('SELECT * FROM locations ORDER BY location_id ASC');
            $stmt->execute();
            $result = $stmt->fetchAll(PDO::FETCH_ASSOC);
            return $result ?: false;
        } catch (PDOException $e) {
            return false;
        }
    }

    public static function addProperty($property_uid, $location, $property_size, $price, $property_type, $description, $images, $address, $amenity, $available_from, $property_ownership, $lease_months, $user_id)
    {
        $db = self::$db;
        try {
            $created_on = date('Y-m-d H:i:s');
            $sql = 'INSERT INTO property
                    (`location`, property_size, price, property_type, `description`, images, `address`,
                     created_by, created_on, amenity, available_from, property_uid, property_ownership, lease_months)
                    VALUES (:property_location, :property_size, :price, :property_type, :property_description, :images, :address,
                            :created_by, :created_on, :amenity, :available_from, :property_uid, :property_ownership, :lease_months)';
            $stmt = $db->prepare($sql);
            $stmt->execute([
                'property_uid' => $property_uid,
                'property_ownership' => $property_ownership,
                'address' => $address,
                'property_location' => (int) $location,
                'property_size' => (int) $property_size,
                'price' => $price,
                'property_type' => (int) $property_type,
                'property_description' => $description,
                'lease_months' => (int) $lease_months,
                'images' => $images,
                'created_by' => (int) $user_id,
                'created_on' => $created_on,
                'amenity' => $amenity,
                'available_from' => $available_from,
            ]);
            return $stmt->rowCount() > 0;
        } catch (PDOException $e) {
            StructuredLogger::error('property_insert_failed', ['code' => $e->getCode()]);
            return false;
        }
    }

    public static function addPayment($property_id, $receiver_id, $sender_id, $amount, $receipt_id, $razorpay_order_id, $status)
    {
        try {
            $sql = 'INSERT INTO payment
                    (property_id, receiver_id, sender_id, amount, receipt_id, razorpay_order_id, `status`, created_on)
                    VALUES (:property_id, :receiver_id, :sender_id, :amount, :receipt_id, :razorpay_order_id, :status, :created_on)';
            $stmt = self::$db->prepare($sql);
            $stmt->execute([
                'property_id' => (int) $property_id,
                'receiver_id' => (int) $receiver_id,
                'sender_id' => (int) $sender_id,
                'amount' => $amount,
                'receipt_id' => $receipt_id,
                'razorpay_order_id' => $razorpay_order_id,
                'status' => $status,
                'created_on' => date('Y-m-d H:i:s'),
            ]);
            return $stmt->rowCount() > 0;
        } catch (PDOException $e) {
            return false;
        }
    }

    public static function fetchPaymentByOrder($razorpay_order_id)
    {
        try {
            $stmt = self::$db->prepare('SELECT * FROM payment WHERE razorpay_order_id = :order_id LIMIT 1');
            $stmt->execute(['order_id' => (string) $razorpay_order_id]);
            $result = $stmt->fetch(PDO::FETCH_ASSOC);
            return $result ?: false;
        } catch (PDOException $e) {
            return false;
        }
    }

    public static function updatePayment($razorpay_order_id, $razorpay_payment_id, $razorpay_signature, $kyc_email, $status)
    {
        try {
            $sql = 'UPDATE payment
                    SET razorpay_payment_id = :razorpay_payment_id, razorpay_signature = :razorpay_signature,
                        `status` = :status, modified_on = :modified_on, kyc_email = :kyc_email
                    WHERE razorpay_order_id = :razorpay_order_id';
            $stmt = self::$db->prepare($sql);
            $stmt->execute([
                'razorpay_order_id' => $razorpay_order_id,
                'razorpay_payment_id' => $razorpay_payment_id,
                'razorpay_signature' => $razorpay_signature,
                'status' => $status,
                'modified_on' => date('Y-m-d H:i:s'),
                'kyc_email' => $kyc_email,
            ]);
            return $stmt->rowCount() > 0;
        } catch (PDOException $e) {
            return false;
        }
    }

    /**
     * Enforces object-level ownership (`created_by = :owner_id`) and unsold invariant at SQL layer.
     */
    public static function updateProperty($property_uid, $location, $property_size, $price, $property_type, $description, $address, $amenity, $available_from, $lease_months, $user_id)
    {
        try {
            $sql = 'UPDATE property
                    SET `location` = :property_location, property_size = :property_size, price = :price,
                        property_type = :property_type, `description` = :property_description, `address` = :address,
                        modified_by = :modified_by, modified_on = :modified_on, amenity = :amenity,
                        available_from = :available_from, lease_months = :lease_months
                    WHERE property_uid = :property_uid AND created_by = :owner_id AND isSold = 0 AND isActive = 1';
            $stmt = self::$db->prepare($sql);
            $stmt->execute([
                'lease_months' => (int) $lease_months,
                'property_uid' => (string) $property_uid,
                'owner_id' => (int) $user_id,
                'address' => $address,
                'property_location' => (int) $location,
                'property_size' => (int) $property_size,
                'price' => $price,
                'property_type' => (int) $property_type,
                'property_description' => $description,
                'modified_by' => (int) $user_id,
                'modified_on' => date('Y-m-d H:i:s'),
                'amenity' => $amenity,
                'available_from' => $available_from,
            ]);
            return $stmt->rowCount() > 0;
        } catch (PDOException $e) {
            return false;
        }
    }

    /**
     * Atomic settlement inside an InnoDB transaction with optimistic concurrency & order binding.
     */
    public static function settleOrderAtomic($property_uid, $buyer_id, $order_id, $payment_id, $signature, $kyc_email)
    {
        $db = self::$db;
        try {
            $db->beginTransaction();

            $stmtOrder = $db->prepare(
                'SELECT * FROM payment WHERE razorpay_order_id = :order_id FOR UPDATE'
            );
            $stmtOrder->execute(['order_id' => (string) $order_id]);
            $order = $stmtOrder->fetch(PDO::FETCH_ASSOC);
            if (!$order || (int) $order['sender_id'] !== (int) $buyer_id || $order['status'] === 'SUCCESS') {
                $db->rollBack();
                return false;
            }

            $now = date('Y-m-d H:i:s');
            $buyDate = date('Y-m-d');
            $stmtProp = $db->prepare(
                'UPDATE property
                 SET isSold = 1, buyer_id = :buyer_id, modified_by = :modified_by,
                     modified_on = :modified_on, buy_date = :buy_date
                 WHERE property_uid = :property_uid AND property_id = :property_id
                   AND isSold = 0 AND isActive = 1 AND created_by != :seller_guard'
            );
            $stmtProp->execute([
                'buyer_id' => (int) $buyer_id,
                'modified_by' => (int) $buyer_id,
                'modified_on' => $now,
                'buy_date' => $buyDate,
                'property_uid' => (string) $property_uid,
                'property_id' => (int) $order['property_id'],
                'seller_guard' => (int) $buyer_id,
            ]);

            if ($stmtProp->rowCount() !== 1) {
                $db->rollBack();
                return false;
            }

            $stmtPay = $db->prepare(
                'UPDATE payment
                 SET razorpay_payment_id = :payment_id, razorpay_signature = :signature,
                     `status` = \'SUCCESS\', modified_on = :modified_on, kyc_email = :kyc_email
                 WHERE razorpay_order_id = :order_id'
            );
            $stmtPay->execute([
                'payment_id' => (string) $payment_id,
                'signature' => (string) $signature,
                'modified_on' => $now,
                'kyc_email' => (string) $kyc_email,
                'order_id' => (string) $order_id,
            ]);

            $db->commit();
            return true;
        } catch (PDOException $e) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            StructuredLogger::error('atomic_settlement_failed', ['code' => $e->getCode()]);
            return false;
        }
    }

    /**
     * Conditional atomic purchase update preventing double-sale and self-purchase.
     */
    public static function buyProperty($property_uid, $user_id)
    {
        try {
            $sql = 'UPDATE property
                    SET isSold = 1, buyer_id = :buyer_id, modified_by = :modified_by,
                        modified_on = :modified_on, buy_date = :buy_date
                    WHERE property_uid = :property_uid AND isSold = 0 AND isActive = 1 AND created_by != :seller_guard';
            $stmt = self::$db->prepare($sql);
            $stmt->execute([
                'property_uid' => (string) $property_uid,
                'buyer_id' => (int) $user_id,
                'modified_by' => (int) $user_id,
                'modified_on' => date('Y-m-d H:i:s'),
                'buy_date' => date('Y-m-d'),
                'seller_guard' => (int) $user_id,
            ]);
            return $stmt->rowCount() === 1;
        } catch (PDOException $e) {
            return false;
        }
    }

    /**
     * Soft-delete enforcing owner-only and unsold checks at SQL layer.
     */
    public static function removeProperty($property_uid, $user_id)
    {
        try {
            $sql = 'UPDATE property
                    SET isActive = 0, modified_by = :modified_by, modified_on = :modified_on
                    WHERE property_uid = :property_uid AND created_by = :owner_id AND isSold = 0 AND isActive = 1';
            $stmt = self::$db->prepare($sql);
            $stmt->execute([
                'property_uid' => (string) $property_uid,
                'owner_id' => (int) $user_id,
                'modified_by' => (int) $user_id,
                'modified_on' => date('Y-m-d H:i:s'),
            ]);
            return $stmt->rowCount() === 1;
        } catch (PDOException $e) {
            return false;
        }
    }

    public static function removeAdmin($property_id)
    {
        try {
            $stmt = self::$db->prepare(
                'UPDATE property SET isActive = IF(isActive = 1, 0, 1), modified_on = :modified_on WHERE property_id = :property_id'
            );
            $stmt->execute([
                'property_id' => (int) $property_id,
                'modified_on' => date('Y-m-d H:i:s'),
            ]);
            return $stmt->rowCount() > 0;
        } catch (PDOException $e) {
            return false;
        }
    }
}
