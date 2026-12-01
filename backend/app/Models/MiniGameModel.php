<?php

declare(strict_types=1);

namespace App\Models;

use CodeIgniter\Model;

/** mini_games: rules là cột compatibility; mini_game_rule_steps vẫn là nguồn chuẩn. */
class MiniGameModel extends Model
{
    protected $table            = 'mini_games';
    protected $primaryKey       = 'id';
    protected $useAutoIncrement = true;
    protected $returnType       = 'array';
    protected $useSoftDeletes   = false;
    protected $allowedFields    = [
        'name', 'description', 'rules', 'min_players', 'max_players',
        'min_minutes', 'max_minutes', 'cover_url', 'tips', 'role_suggestions', 'is_published',
    ];
    protected $useTimestamps = true;
    protected $createdField  = 'created_at';
    protected $updatedField  = 'updated_at';

    protected $validationRules = [
        'name' => 'required|max_length[255]',
    ];
}
