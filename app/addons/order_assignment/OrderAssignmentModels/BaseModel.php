<?php
namespace Tygh\Addons\OrderAssignment\Models;

use Tygh\Database\Connection;
use Tygh\Registry;

abstract class BaseModel
{
    /**
     * @var Connection
     */
    protected $db;
    
    /**
     * @var string Table name
     */
    protected $table;
    
    /**
     * @var string Primary key
     */
    protected $primaryKey = 'id';
    
    /**
     * Constructor
     * 
     * @param Connection $db
     */
    public function __construct(Connection $db)
    {
        $this->db = $db;
    }
    
    /**
     * Get all records
     * 
     * @param array $conditions
     * @param int $limit
     * @param int $offset
     * @return array
     */
    public function getAll(array $conditions = [], $limit = 0, $offset = 0)
    {
        $where = $this->buildWhereClause($conditions);
        
        $sql = "SELECT * FROM {$this->table} WHERE 1 {$where}";
        
        if ($limit > 0) {
            $sql .= " LIMIT {$limit}";
            if ($offset > 0) {
                $sql .= " OFFSET {$offset}";
            }
        }
        
        return $this->db->getArray($sql);
    }
    
    /**
     * Get single record by ID
     * 
     * @param int $id
     * @return array|null
     */
    public function getById($id)
    {
        return $this->db->getRow(
            "SELECT * FROM {$this->table} WHERE {$this->primaryKey} = ?i",
            $id
        );
    }
    
    /**
     * Create new record
     * 
     * @param array $data
     * @return int|bool
     */
    public function create(array $data)
    {
        $data['created_at'] = TIME;
        $data['updated_at'] = TIME;
        $data['company_id'] = $data['company_id'] ?? Registry::get('runtime.company_id');
        
        return $this->db->query(
            "INSERT INTO {$this->table} ?e",
            $data
        );
    }
    
    /**
     * Update record
     * 
     * @param int $id
     * @param array $data
     * @return bool
     */
    public function update($id, array $data)
    {
        $data['updated_at'] = TIME;
        
        return $this->db->query(
            "UPDATE {$this->table} SET ?u WHERE {$this->primaryKey} = ?i",
            $data,
            $id
        );
    }
    
    /**
     * Delete record
     * 
     * @param int $id
     * @return bool
     */
    public function delete($id)
    {
        return $this->db->query(
            "DELETE FROM {$this->table} WHERE {$this->primaryKey} = ?i",
            $id
        );
    }
    
    /**
     * Count records
     * 
     * @param array $conditions
     * @return int
     */
    public function count(array $conditions = [])
    {
        $where = $this->buildWhereClause($conditions);
        
        return (int) $this->db->getField(
            "SELECT COUNT(*) FROM {$this->table} WHERE 1 {$where}"
        );
    }
    
    /**
     * Build WHERE clause from conditions
     * 
     * @param array $conditions
     * @return string
     */
    protected function buildWhereClause(array $conditions)
    {
        $where = '';
        
        foreach ($conditions as $field => $value) {
            if (is_array($value)) {
                $where .= $this->db->quote(" AND {$field} IN (?a)", $value);
            } else {
                $where .= $this->db->quote(" AND {$field} = ?s", $value);
            }
        }
        
        return $where;
    }
}