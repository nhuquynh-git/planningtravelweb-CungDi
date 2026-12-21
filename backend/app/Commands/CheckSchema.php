<?php

declare(strict_types=1);

namespace App\Commands;

use CodeIgniter\CLI\BaseCommand;
use CodeIgniter\CLI\CLI;
use Config\Database;

/**
 * So sánh schema DB hiện tại với SPEC §3/§4.
 *
 * Một số deviation đã được team chấp thuận (xem AGENTS.md "Trạng thái") vẫn được
 * đánh giá PASS nhưng có ghi chú rõ trong cột Chi tiết:
 *  - FK sang users/plans dùng INT UNSIGNED thay vì BIGINT UNSIGNED.
 *  - Cột sinh dùng VIRTUAL thay vì STORED.
 *  - Giữ giá trị enum legacy trong thời gian chuyển tiếp.
 */
class CheckSchema extends BaseCommand
{
    protected $group       = 'Database';
    protected $name        = 'check:schema';
    protected $description = 'Kiểm tra schema với docs/SPEC.md §3/§4 (bảng PASS/FAIL).';

    private $db;

    /** @var list<array{0:string,1:string,2:string}> */
    private array $rows = [];

    public function run(array $params): int
    {
        $this->db = Database::connect();

        CLI::write('KIỂM TRA SCHEMA THEO docs/SPEC.md', 'yellow');
        CLI::write('DB: ' . $this->db->database . ' | ' . $this->db->hostname, 'yellow');
        CLI::write('');

        $this->checkTables();
        $this->checkColumns();
        $this->checkTypes();
        $this->checkEnums();
        $this->checkCityCatalog();
        $this->checkNewbieMissions();
        $this->checkUniques();
        $this->checkChecks();
        $this->checkForeignKeys();
        $this->checkInsertViolations();

        $this->printTable();

        $pass = 0;
        $fail = 0;
        foreach ($this->rows as $row) {
            $row[1] === 'PASS' ? $pass++ : $fail++;
        }
        CLI::write('');
        CLI::write("TỔNG: PASS={$pass} FAIL={$fail}", $fail === 0 ? 'green' : 'red');

        return $fail === 0 ? 0 : 1;
    }

    // ------------------------------------------------------------------ tables

    private function checkTables(): void
    {
        $expected = [
            'users', 'auth_identities', 'verification_codes', 'credit_orders', 'credit_ledger',
            'reports', 'plans', 'plan_members', 'plan_likes', 'plan_saves', 'plan_comments',
            'plan_shares', 'routes', 'location_items', 'locations', 'location_reviews',
            'affiliate_links', 'mini_games', 'mini_game_tags', 'notifications', 'expense_shares',
            'ai_conversations', 'ai_messages', 'ai_proposals', 'ai_drafts', 'ai_usage_daily',
            'ai_budget_daily',
        ];
        $missing = [];
        foreach ($expected as $table) {
            if (! $this->db->tableExists($table)) {
                $missing[] = $table;
            }
        }
        $this->add(
            'Đủ 27 bảng SPEC §4',
            $missing,
            $missing === [] ? '27/27 bảng tồn tại' : 'Thiếu: ' . implode(', ', $missing)
        );
    }

    // ----------------------------------------------------------------- columns

    private function checkColumns(): void
    {
        $expected = [
            'users'                 => ['id','username','email','password_hash','name','avatar_url','premium_credits','smart_plan_uses','role','created_at','updated_at'],
            'auth_identities'        => ['id','user_id','provider','provider_user_id','created_at'],
            'verification_codes'     => ['id','user_id','email','purpose','code_hash','expires_at','attempts','used_at','created_at'],
            'credit_orders'          => ['id','user_id','package','credits','amount_paid','payment_method','transaction_ref','status','paid_at','created_at','gateway_payload','expires_at'],
            'credit_ledger'          => ['id','user_id','order_id','plan_id','type','delta','balance_after','created_at','refund_plan_key'],
            'reports'                => ['id','reporter_id','reported_plan_id','reported_comment_id','reported_review_id','reason','description','status','handled_by','resolution_note','handled_at','created_at'],
            'plans'                  => ['id','owner_id','invite_code','title','destination','description','plan_tier','type','plan_photo_url','status','visibility','estimated_total_cost','actual_total_cost','start_date','end_date','upgraded_at','copied_from_plan_id','credit_refunded_at','ai_messages_used','is_official','created_at','updated_at'],
            'plan_members'           => ['id','user_id','plan_id','role','status','joined_at','left_at','created_at'],
            'plan_likes'             => ['id','user_id','plan_id','created_at'],
            'plan_saves'             => ['id','user_id','plan_id','created_at'],
            'plan_comments'          => ['id','plan_id','user_id','parent_comment_id','content','status','created_at','updated_at'],
            'plan_shares'            => ['id','plan_id','user_id','channel','created_at'],
            'routes'                 => ['id','plan_id','name','order_index','day_number','anchor_item_id','total_distance','total_duration_minutes','created_at'],
            'location_items'         => ['id','route_id','location_id','category','order_index','estimated_cost','actual_cost','scheduled_time','note','travel_mode','distance_from_anchor_m','duration_from_anchor_min','distance_from_prev_m','duration_from_prev_min','created_at'],
            'locations'              => ['id','provider','provider_place_id','coords_cached_at','lat','lng','name','address','description','created_at'],
            'location_reviews'       => ['id','user_id','location_id','rating','comment','photo_url','created_at','updated_at'],
            'affiliate_links'        => ['id','location_id','mini_game_id','provider','link_type','title','image_url','price','url','active','created_at'],
            'mini_games'             => ['id','name','description','rules','min_players','max_players','min_minutes','max_minutes','cover_url','created_at'],
            'mini_game_tags'         => ['id','mini_game_id','tag_type','value','created_at'],
            'notifications'          => ['id','recipient_id','actor_id','type','plan_id','comment_id','data','group_key','count','is_read','created_at'],
            'expense_shares'         => ['id','plan_id','plan_member_id','location_item_id','amount_owed','amount_paid','status','paid_at','covered_by_share_id','created_at'],
            'ai_conversations'       => ['id','user_id','plan_id','kind','created_at'],
            'ai_messages'            => ['id','conversation_id','role','content','model','input_tokens','output_tokens','status','created_at'],
            'ai_proposals'           => ['id','message_id','plan_id','payload','status','applied_at','created_at'],
            'ai_drafts'              => ['id','user_id','conversation_id','payload','status','saved_plan_id','created_at'],
            'ai_usage_daily'         => ['id','user_id','plan_id','usage_date','kind','count','plan_key','created_at'],
            'ai_budget_daily'        => ['id','usage_date','total_tokens','estimated_cost','disabled','created_at'],
        ];

        $bad = [];
        foreach ($expected as $table => $columns) {
            if (! $this->db->tableExists($table)) {
                continue;
            }
            $actual = $this->columnNames($table);
            $missing = array_values(array_diff($columns, $actual));
            if ($missing !== []) {
                $bad[] = $table . ': ' . implode(',', $missing);
            }
        }
        $this->add('Đủ cột theo SPEC §4', $bad, $bad === [] ? '27/27 bảng có đủ cột' : implode(' | ', $bad));
    }

    private function checkTypes(): void
    {
        $checks = [];
        foreach (array_keys($this->specTables()) as $table) {
            $checks[] = [$table . '.id', $table, 'id', '/^(bigint|int) unsigned$/', 'BIGINT theo SPEC; INT UNSIGNED = deviation đã chấp thuận'];
        }
        foreach ([
            ['plans.estimated_total_cost', 'plans', 'estimated_total_cost'],
            ['plans.actual_total_cost', 'plans', 'actual_total_cost'],
            ['location_items.estimated_cost', 'location_items', 'estimated_cost'],
            ['location_items.actual_cost', 'location_items', 'actual_cost'],
            ['expense_shares.amount_owed', 'expense_shares', 'amount_owed'],
            ['expense_shares.amount_paid', 'expense_shares', 'amount_paid'],
            ['credit_orders.amount_paid', 'credit_orders', 'amount_paid'],
            ['affiliate_links.price', 'affiliate_links', 'price'],
            ['ai_budget_daily.estimated_cost', 'ai_budget_daily', 'estimated_cost'],
        ] as [$label, $table, $column]) {
            $checks[] = [$label, $table, $column, '/^bigint( unsigned)?$/', 'BIGINT số nguyên VND'];
        }
        $checks[] = ['users.premium_credits', 'users', 'premium_credits', '/^int unsigned$/', 'INT UNSIGNED >= 0'];
        $checks[] = ['users.smart_plan_uses', 'users', 'smart_plan_uses', '/^int unsigned$/', 'INT UNSIGNED >= 0'];
        $checks[] = ['location_reviews.rating', 'location_reviews', 'rating', '/^tinyint unsigned$/', 'TINYINT 1..5'];
        $checks[] = ['verification_codes.attempts', 'verification_codes', 'attempts', '/^tinyint unsigned$/', 'TINYINT'];
        $checks[] = ['ai_messages.input_tokens', 'ai_messages', 'input_tokens', '/^int unsigned$/', 'INT UNSIGNED'];
        $checks[] = ['notifications.count', 'notifications', 'count', '/^int unsigned$/', 'INT UNSIGNED'];

        $bad = [];
        foreach ($checks as [$label, $table, $column, $pattern, $note]) {
            if (! $this->db->fieldExists($column, $table)) {
                continue; // đã báo ở phần cột
            }
            $type = $this->columnType($table, $column);
            if (! preg_match($pattern, $type)) {
                $bad[] = $label . '=' . $type . ' (' . $note . ')';
            }
        }
        $this->add('Kiểu cột (id/tiền/số)', $bad, $bad === [] ? 'Đúng kiểu (có deviation đã chấp thuận)' : implode(' | ', $bad));
    }

    // ------------------------------------------------------------------- enums

    private function checkEnums(): void
    {
        $expected = [
            'users.role'                  => ['user','admin'],
            'auth_identities.provider'    => ['google','facebook'],
            'locations.provider'         => ['google','goong','osm','manual'],
            'verification_codes.purpose'  => ['reset_password','verify_email'],
            'credit_orders.package'       => ['credits_1','credits_10','credits_20'],
            'credit_orders.payment_method'=> ['momo','bank','zalopay'],
            'credit_orders.status'        => ['pending','success','failed','refunded'],
            'credit_ledger.type'          => ['purchase','consume_create','consume_upgrade','refund','adjust'],
            'plans.plan_tier'             => ['standard','premium'],
            'plans.type'                  => ['nghi_duong','sinh_thai','kham_pha','mao_hiem','giai_tri','resort','eco','adventure','entertainment','food_shopping','mice','culture','sport'],
            'plans.status'                => ['active','hidden_by_admin','deleted'],
            'plans.visibility'            => ['private','public'],
            'plan_members.role'           => ['truong_nhom','thanh_vien'],
            'plan_members.status'         => ['pending','active','left','removed','rejected','cancelled'],
            'plan_comments.status'        => ['visible','hidden','deleted'],
            'plan_shares.channel'         => ['copy_link','facebook','zalo','other'],
            'location_items.category'     => ['di_chuyen','noi_o','an_uong','ca_phe','vui_choi','mua_sam'],
            'location_items.travel_mode'  => ['motorbike','car','walking'],
            'expense_shares.status'       => ['unpaid','paid','covers_other','covered','advanced','short','waived'],
            'reports.reason'              => ['spam','offensive','inappropriate_photo','other'],
            'reports.status'              => ['pending','resolved','dismissed'],
            'affiliate_links.link_type'   => ['hotel','ticket','transport','product'],
            'mini_game_tags.tag_type'     => ['equipment','setting'],
            'notifications.type'          => ['plan_like','plan_comment','comment_reply','join_request','join_accepted','join_rejected','member_removed','member_left','cost_updated','saved_plan_unavailable','plan_upgraded','plan_deleted','credit_refunded','plan_updated','plan_hidden','credit_purchased','location_submission_pending','location_submission_approved','location_submission_rejected','location_review_pending','location_review_approved','location_review_rejected'],
            'ai_conversations.kind'       => ['draft_plan','plan_assistant'],
            'ai_messages.role'            => ['user','assistant','tool'],
            'ai_messages.status'          => ['ok','error','blocked'],
            'ai_proposals.status'         => ['pending','applied','dismissed'],
            'ai_drafts.status'            => ['draft','saved','discarded'],
            'ai_usage_daily.kind'         => ['draft','assistant'],
        ];
        $allowedExtra = [
            'plan_members.status'         => ['inactive'],
            'expense_shares.status'       => ['partial','pays_for_all','free'],
            'notifications.type'          => ['premium_expiring'],
        ];

        $bad = [];
        $notes = [];
        foreach ($expected as $key => $values) {
            [$table, $column] = explode('.', $key, 2);
            if (! $this->db->fieldExists($column, $table)) {
                continue;
            }
            $actual = $this->enumValues($table, $column);
            if ($actual === []) {
                $bad[] = $key . ' không phải ENUM/CHECK IN';
                continue;
            }
            $missing = array_values(array_diff($values, $actual));
            if ($missing !== []) {
                $bad[] = $key . ' thiếu: ' . implode(',', $missing);
                continue;
            }
            $extra = array_values(array_diff($actual, $values));
            $unexpected = array_values(array_diff($extra, $allowedExtra[$key] ?? []));
            if ($unexpected !== []) {
                $bad[] = $key . ' thừa: ' . implode(',', $unexpected);
            } elseif ($extra !== []) {
                $notes[] = $key . ' giữ legacy: ' . implode(',', $extra);
            }
        }
        $detail = $bad === [] ? count($expected) . ' enum khớp' . ($notes === [] ? '' : ' (' . implode('; ', $notes) . ')') : implode(' | ', $bad);
        $this->add('Enum SPEC §3 (ENUM hoặc CHECK IN)', $bad, $detail);
    }

    // ----------------------------------------------------------------- uniques

    private function checkCityCatalog(): void
    {
        $missing = [];
        if (! $this->db->tableExists('cities')) {
            $missing[] = 'cities';
        } else {
            $missing = array_merge($missing, array_map(
                static fn (string $column): string => 'cities.' . $column,
                array_diff(
                    ['geoname_id', 'name', 'name_vi', 'ascii_name', 'alternate_names', 'country_code', 'feature_type', 'capital_geoname_id', 'admin1_geoname_id', 'latitude', 'longitude', 'population'],
                    $this->columnNames('cities')
                )
            ));
        }
        foreach ([
            ['plans', 'destination_city_id'],
            ['location_items', 'city_geoname_id'],
            ['locations', 'city_geoname_id'],
        ] as [$table, $column]) {
            if (! $this->db->fieldExists($column, $table)) {
                $missing[] = $table . '.' . $column;
            }
        }

        $this->add(
            'Danh mục thành phố và liên kết lịch trình',
            $missing,
            $missing === [] ? 'Bảng và cột thành phố/vùng tồn tại' : 'Thiếu: ' . implode(', ', $missing)
        );
        $destinationMissing = [];
        if (! $this->db->tableExists('plan_destinations')) {
            $destinationMissing[] = 'plan_destinations';
        } else {
            $destinationMissing = array_merge($destinationMissing, array_map(
                static fn (string $column): string => 'plan_destinations.' . $column,
                array_diff(['id', 'plan_id', 'city_geoname_id', 'created_at'], $this->columnNames('plan_destinations'))
            ));
        }
        $this->add(
            'Nhiều điểm đến trên plan',
            $destinationMissing,
            $destinationMissing === [] ? 'plan_destinations và quan hệ vùng tồn tại' : 'Thiếu: ' . implode(', ', $destinationMissing)
        );
    }

    private function checkNewbieMissions(): void
    {
        $missing = [];
        $expected = [
            'newbie_mission_settings' => ['id', 'campaign_start_at', 'created_at'],
            'newbie_mission_accounts' => ['user_id', 'certificate_code', 'verification_status', 'completed_at', 'reviewed_at', 'rewarded_at', 'created_at', 'updated_at'],
            'newbie_mission_events' => ['id', 'user_id', 'event_type', 'reference_key', 'created_at'],
        ];
        foreach ($expected as $table => $columns) {
            if (! $this->db->tableExists($table)) {
                $missing[] = $table;
                continue;
            }
            $missing = array_merge($missing, array_map(
                static fn (string $column): string => $table . '.' . $column,
                array_diff($columns, $this->columnNames($table))
            ));
        }
        $this->add(
            'Nhiệm vụ tân thủ',
            $missing,
            $missing === [] ? 'Bảng tiến độ, chứng nhận và sự kiện tồn tại' : 'Thiếu: ' . implode(', ', $missing)
        );
    }

    private function checkUniques(): void
    {
        $checks = [
            ['users.username', 'users', ['username']],
            ['users.email', 'users', ['email']],
            ['plans.invite_code', 'plans', ['invite_code']],
            ['credit_orders.transaction_ref', 'credit_orders', ['transaction_ref']],
            ['plan_members(user_id,plan_id)', 'plan_members', ['user_id','plan_id']],
            ['plan_likes(user_id,plan_id)', 'plan_likes', ['user_id','plan_id']],
            ['plan_saves(user_id,plan_id)', 'plan_saves', ['user_id','plan_id']],
            ['location_reviews(user_id,location_id)', 'location_reviews', ['user_id','location_id']],
            ['expense_shares(plan_member_id,location_item_id)', 'expense_shares', ['plan_member_id','location_item_id']],
            ['locations(provider,provider_place_id)', 'locations', ['provider','provider_place_id']],
            ['ai_usage_daily(user_id,plan_key,usage_date,kind)', 'ai_usage_daily', ['user_id','plan_key','usage_date','kind']],
            ['ai_budget_daily.usage_date', 'ai_budget_daily', ['usage_date']],
            ['credit_ledger.refund_plan_key', 'credit_ledger', ['refund_plan_key']],
        ];

        $bad = [];
        foreach ($checks as [$label, $table, $columns]) {
            if (! $this->db->tableExists($table)) {
                $bad[] = $label . ' (thiếu bảng)';
                continue;
            }
            if (! $this->hasUnique($table, $columns)) {
                $bad[] = $label;
            }
        }
        $this->add('UNIQUE theo yêu cầu', $bad, $bad === [] ? count($checks) . ' UNIQUE đúng' : 'Thiếu: ' . implode(', ', $bad));
    }

    private function checkChecks(): void
    {
        $checks = [
            ['users.premium_credits >= 0', 'users', 'chk_users_premium_credits'],
            ['location_reviews.rating 1..5', 'location_reviews', 'chk_location_reviews_rating'],
            ['reports đúng một reported_*', 'reports', 'chk_reports_single_target'],
            ['affiliate_links đúng một target', 'affiliate_links', 'chk_affiliate_links_single_target'],
        ];
        $bad = [];
        foreach ($checks as [$label, $table, $constraint]) {
            if ($this->checkClause($table, $constraint) === null) {
                $bad[] = $label;
            }
        }
        $this->add('CHECK theo yêu cầu', $bad, $bad === [] ? count($checks) . ' CHECK tồn tại' : 'Thiếu: ' . implode(', ', $bad));
    }

    private function checkForeignKeys(): void
    {
        $checks = [
            ['auth_identities.user_id', 'auth_identities', 'user_id', 'users', 'id'],
            ['verification_codes.user_id', 'verification_codes', 'user_id', 'users', 'id'],
            ['credit_orders.user_id', 'credit_orders', 'user_id', 'users', 'id'],
            ['credit_ledger.user_id', 'credit_ledger', 'user_id', 'users', 'id'],
            ['credit_ledger.order_id', 'credit_ledger', 'order_id', 'credit_orders', 'id'],
            ['credit_ledger.plan_id', 'credit_ledger', 'plan_id', 'plans', 'id'],
            ['reports.reporter_id', 'reports', 'reporter_id', 'users', 'id'],
            ['reports.handled_by', 'reports', 'handled_by', 'users', 'id'],
            ['reports.reported_plan_id', 'reports', 'reported_plan_id', 'plans', 'id'],
            ['reports.reported_comment_id', 'reports', 'reported_comment_id', 'plan_comments', 'id'],
            ['reports.reported_review_id', 'reports', 'reported_review_id', 'location_reviews', 'id'],
            ['plans.owner_id', 'plans', 'owner_id', 'users', 'id'],
            ['plans.copied_from_plan_id', 'plans', 'copied_from_plan_id', 'plans', 'id'],
            ['plan_members.plan_id', 'plan_members', 'plan_id', 'plans', 'id'],
            ['plan_members.user_id', 'plan_members', 'user_id', 'users', 'id'],
            ['plan_likes.user_id', 'plan_likes', 'user_id', 'users', 'id'],
            ['plan_likes.plan_id', 'plan_likes', 'plan_id', 'plans', 'id'],
            ['plan_saves.user_id', 'plan_saves', 'user_id', 'users', 'id'],
            ['plan_saves.plan_id', 'plan_saves', 'plan_id', 'plans', 'id'],
            ['plan_comments.user_id', 'plan_comments', 'user_id', 'users', 'id'],
            ['plan_comments.plan_id', 'plan_comments', 'plan_id', 'plans', 'id'],
            ['plan_comments.parent_comment_id', 'plan_comments', 'parent_comment_id', 'plan_comments', 'id'],
            ['plan_shares.user_id', 'plan_shares', 'user_id', 'users', 'id'],
            ['plan_shares.plan_id', 'plan_shares', 'plan_id', 'plans', 'id'],
            ['routes.plan_id', 'routes', 'plan_id', 'plans', 'id'],
            ['routes.anchor_item_id', 'routes', 'anchor_item_id', 'location_items', 'id'],
            ['location_items.route_id', 'location_items', 'route_id', 'routes', 'id'],
            ['location_items.location_id', 'location_items', 'location_id', 'locations', 'id'],
            ['location_reviews.user_id', 'location_reviews', 'user_id', 'users', 'id'],
            ['location_reviews.location_id', 'location_reviews', 'location_id', 'locations', 'id'],
            ['affiliate_links.location_id', 'affiliate_links', 'location_id', 'locations', 'id'],
            ['affiliate_links.mini_game_id', 'affiliate_links', 'mini_game_id', 'mini_games', 'id'],
            ['mini_game_tags.mini_game_id', 'mini_game_tags', 'mini_game_id', 'mini_games', 'id'],
            ['notifications.recipient_id', 'notifications', 'recipient_id', 'users', 'id'],
            ['notifications.actor_id', 'notifications', 'actor_id', 'users', 'id'],
            ['notifications.plan_id', 'notifications', 'plan_id', 'plans', 'id'],
            ['notifications.comment_id', 'notifications', 'comment_id', 'plan_comments', 'id'],
            ['expense_shares.plan_id', 'expense_shares', 'plan_id', 'plans', 'id'],
            ['expense_shares.plan_member_id', 'expense_shares', 'plan_member_id', 'plan_members', 'id'],
            ['expense_shares.location_item_id', 'expense_shares', 'location_item_id', 'location_items', 'id'],
            ['expense_shares.covered_by_share_id', 'expense_shares', 'covered_by_share_id', 'expense_shares', 'id'],
            ['ai_conversations.user_id', 'ai_conversations', 'user_id', 'users', 'id'],
            ['ai_conversations.plan_id', 'ai_conversations', 'plan_id', 'plans', 'id'],
            ['ai_messages.conversation_id', 'ai_messages', 'conversation_id', 'ai_conversations', 'id'],
            ['ai_proposals.message_id', 'ai_proposals', 'message_id', 'ai_messages', 'id'],
            ['ai_proposals.plan_id', 'ai_proposals', 'plan_id', 'plans', 'id'],
            ['ai_drafts.user_id', 'ai_drafts', 'user_id', 'users', 'id'],
            ['ai_drafts.conversation_id', 'ai_drafts', 'conversation_id', 'ai_conversations', 'id'],
            ['ai_drafts.saved_plan_id', 'ai_drafts', 'saved_plan_id', 'plans', 'id'],
            ['ai_usage_daily.user_id', 'ai_usage_daily', 'user_id', 'users', 'id'],
            ['ai_usage_daily.plan_id', 'ai_usage_daily', 'plan_id', 'plans', 'id'],
        ];

        $bad = [];
        foreach ($checks as [$label, $table, $column, $refTable, $refColumn]) {
            $ok = false;
            foreach ($this->fkRules($table, $column) as $fk) {
                if ($fk['ref_table'] === $refTable && $fk['ref_column'] === $refColumn) {
                    $ok = true;
                    break;
                }
            }
            if (! $ok) {
                $bad[] = $label;
            }
        }
        $this->add('FK tồn tại & đúng hướng', $bad, $bad === [] ? count($checks) . ' FK đúng' : 'Sai/thiếu: ' . implode(', ', $bad));
    }

    // ---------------------------------------------------------- insert probes

    private function checkInsertViolations(): void
    {
        $tests = [
            [
                'INSERT premium_credits âm',
                static function ($db, array &$ctx): void {},
                static function ($db, array &$ctx): void {
                    $db->table('users')->insert([
                        'username'        => 'sck_' . bin2hex(random_bytes(5)),
                        'premium_credits' => -1,
                        'role'            => 'user',
                    ]);
                },
            ],
            [
                'INSERT refund thứ 2 cùng plan',
                function ($db, array &$ctx): void {
                    $ctx['user_id'] = $this->firstUserId($db);
                    $db->table('plans')->insert($this->planRow($ctx['user_id']));
                    $ctx['plan_id'] = $db->insertID();
                    $db->table('credit_ledger')->insert([
                        'user_id' => $ctx['user_id'], 'plan_id' => $ctx['plan_id'],
                        'type' => 'refund', 'delta' => 1, 'balance_after' => 1,
                    ]);
                },
                static function ($db, array &$ctx): void {
                    $db->table('credit_ledger')->insert([
                        'user_id' => $ctx['user_id'], 'plan_id' => $ctx['plan_id'],
                        'type' => 'refund', 'delta' => 1, 'balance_after' => 2,
                    ]);
                },
            ],
            [
                'INSERT 2 review cùng user+location',
                function ($db, array &$ctx): void {
                    $ctx['user_id'] = $this->firstUserId($db);
                    $db->table('locations')->insert([
                        'provider' => 'google', 'provider_place_id' => 'sck-' . bin2hex(random_bytes(5)),
                        'name' => 'Schema check', 'created_at' => date('Y-m-d H:i:s'),
                    ]);
                    $ctx['location_id'] = $db->insertID();
                    $db->table('location_reviews')->insert([
                        'user_id' => $ctx['user_id'], 'location_id' => $ctx['location_id'], 'rating' => 5,
                    ]);
                },
                static function ($db, array &$ctx): void {
                    $db->table('location_reviews')->insert([
                        'user_id' => $ctx['user_id'], 'location_id' => $ctx['location_id'], 'rating' => 4,
                    ]);
                },
            ],
            [
                'INSERT report có 2 đối tượng',
                function ($db, array &$ctx): void {
                    $ctx['user_id'] = $this->firstUserId($db);
                    $db->table('plans')->insert($this->planRow($ctx['user_id']));
                    $ctx['plan_id'] = $db->insertID();
                    $db->table('plan_comments')->insert([
                        'plan_id' => $ctx['plan_id'], 'user_id' => $ctx['user_id'], 'content' => 'sck',
                    ]);
                    $ctx['comment_id'] = $db->insertID();
                },
                static function ($db, array &$ctx): void {
                    $db->table('reports')->insert([
                        'reporter_id' => $ctx['user_id'],
                        'reported_plan_id' => $ctx['plan_id'],
                        'reported_comment_id' => $ctx['comment_id'],
                        'reason' => 'spam',
                    ]);
                },
            ],
            [
                'INSERT affiliate có 2 target',
                function ($db, array &$ctx): void {
                    $db->table('locations')->insert([
                        'provider' => 'google', 'provider_place_id' => 'sck-' . bin2hex(random_bytes(5)),
                        'name' => 'Schema check', 'created_at' => date('Y-m-d H:i:s'),
                    ]);
                    $ctx['location_id'] = $db->insertID();
                    $db->table('mini_games')->insert([
                        'name' => 'sck-' . bin2hex(random_bytes(5)),
                        'min_players' => 1, 'max_players' => 4, 'min_minutes' => 10, 'max_minutes' => 60,
                    ]);
                    $ctx['game_id'] = $db->insertID();
                },
                static function ($db, array &$ctx): void {
                    $db->table('affiliate_links')->insert([
                        'location_id' => $ctx['location_id'], 'mini_game_id' => $ctx['game_id'],
                        'provider' => 'sck', 'link_type' => 'product', 'title' => 'sck',
                        'url' => 'https://example.com', 'price' => 0, 'active' => 1,
                    ]);
                },
            ],
        ];

        // Mặc định CI4 không ném exception cho query lỗi trong transaction.
        $this->db->transException(true);
        // Kiểu INT UNSIGNED tự kẹt số âm về 0 nếu MySQL không ở chế độ strict.
        $modeRow = $this->db->query('SELECT @@SESSION.sql_mode AS mode_value')->getRowArray();
        $oldMode = (string) ($modeRow['mode_value'] ?? '');
        $this->db->query("SET SESSION sql_mode = 'STRICT_TRANS_TABLES,NO_ENGINE_SUBSTITUTION'");
        foreach ($tests as [$label, $prepare, $violate]) {
            $ctx = [];
            $this->db->transStart();
            $blocked = false;
            $detail = 'INSERT KHÔNG bị chặn';
            try {
                $prepare($this->db, $ctx);
                try {
                    $violate($this->db, $ctx);
                } catch (\Throwable $e) {
                    $blocked = true;
                    $detail = 'đã chặn: ' . mb_substr(str_replace(["\n", "\r"], ' ', $e->getMessage()), 0, 90);
                }
            } catch (\Throwable $e) {
                $detail = 'setup lỗi: ' . mb_substr(str_replace(["\n", "\r"], ' ', $e->getMessage()), 0, 90);
            } finally {
                // transException(true) có thể đã tự rollback khi query lỗi.
                try {
                    $this->db->transRollback();
                } catch (\Throwable $e) {
                    // Không làm gì: transaction đã đóng.
                }
            }
            $this->add($label, $blocked ? [] : ['violation'], $detail);
        }
        $this->db->query("SET SESSION sql_mode = '" . $this->db->escapeString($oldMode) . "'");
    }

    // ----------------------------------------------------------------- helpers

    /** @param list<string> $bad */
    private function add(string $label, array $bad, string $detail): void
    {
        $this->rows[] = [$label, $bad === [] ? 'PASS' : 'FAIL', $detail];
    }

    private function printTable(): void
    {
        CLI::write('');
        CLI::write(sprintf('%-52s %-6s %s', 'MỤC', 'KẾT QUẢ', 'CHI TIẾT'), 'yellow');
        CLI::write(str_repeat('-', 130));
        foreach ($this->rows as [$label, $status, $detail]) {
            CLI::write(sprintf('%-52s %-6s %s', mb_substr($label, 0, 52), $status, mb_substr($detail, 0, 200)), $status === 'PASS' ? 'green' : 'red');
        }
    }

    private function specTables(): array
    {
        return array_fill_keys([
            'users','auth_identities','verification_codes','credit_orders','credit_ledger','reports',
            'plans','plan_members','plan_likes','plan_saves','plan_comments','plan_shares','routes',
            'location_items','locations','location_reviews','affiliate_links','mini_games','mini_game_tags',
            'notifications','expense_shares','ai_conversations','ai_messages','ai_proposals','ai_drafts',
            'ai_usage_daily','ai_budget_daily',
        ], true);
    }

    private function columnNames(string $table): array
    {
        $rows = $this->db->query(
            'SELECT COLUMN_NAME FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? ORDER BY ORDINAL_POSITION',
            [$table]
        )->getResultArray();

        return array_map(static fn (array $r): string => $r['COLUMN_NAME'], $rows);
    }

    private function columnType(string $table, string $column): string
    {
        $row = $this->db->query(
            'SELECT COLUMN_TYPE FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?',
            [$table, $column]
        )->getRowArray();

        return strtolower((string) ($row['COLUMN_TYPE'] ?? ''));
    }

    private function enumValues(string $table, string $column): array
    {
        $type = $this->columnType($table, $column);
        if (str_starts_with($type, 'enum(')) {
            preg_match_all("/'([^']*)'/", $type, $m);

            return $m[1];
        }

        $checks = $this->db->query(
            'SELECT c.CHECK_CLAUSE FROM information_schema.CHECK_CONSTRAINTS c
             JOIN information_schema.TABLE_CONSTRAINTS t
               ON t.CONSTRAINT_SCHEMA = c.CONSTRAINT_SCHEMA AND t.CONSTRAINT_NAME = c.CONSTRAINT_NAME
             WHERE c.CONSTRAINT_SCHEMA = DATABASE() AND t.TABLE_NAME = ?',
            [$table]
        )->getResultArray();

        $col = preg_quote(strtolower($column), '/');
        $normalized = [];
        foreach ($checks as $row) {
            $normalized[] = strtolower(str_replace(['`', '_utf8mb4', '\\'], '', (string) $row['CHECK_CLAUSE']));
        }
        // Ưu tiên CHECK dạng "<col> IN (...)" trên mọi constraint.
        foreach ($normalized as $clause) {
            if (preg_match('/\b' . $col . '\s+in\s*\(([^)]*)\)/', $clause, $m)) {
                preg_match_all("/'([^']*)'/", $m[1], $v);

                return $v[1];
            }
        }
        // CHECK tổng hợp kiểu: tag_type='equipment' AND value IN (...) OR tag_type='setting' AND ...
        foreach ($normalized as $clause) {
            if (preg_match_all('/\b' . $col . '\s*=\s*\'([^\']*)\'/', $clause, $v) && $v[1] !== []) {
                return array_values(array_unique($v[1]));
            }
        }

        return [];
    }

    private function hasUnique(string $table, array $columns): bool
    {
        $rows = $this->db->query(
            'SELECT INDEX_NAME, COLUMN_NAME, NON_UNIQUE FROM information_schema.STATISTICS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND NON_UNIQUE = 0
             ORDER BY INDEX_NAME, SEQ_IN_INDEX',
            [$table]
        )->getResultArray();

        $grouped = [];
        foreach ($rows as $row) {
            $grouped[$row['INDEX_NAME']][] = $row['COLUMN_NAME'];
        }
        foreach ($grouped as $cols) {
            if ($cols === $columns) {
                return true;
            }
        }

        return false;
    }

    private function checkClause(string $table, string $constraint): ?string
    {
        $row = $this->db->query(
            'SELECT c.CHECK_CLAUSE FROM information_schema.CHECK_CONSTRAINTS c
             JOIN information_schema.TABLE_CONSTRAINTS t
               ON t.CONSTRAINT_SCHEMA = c.CONSTRAINT_SCHEMA AND t.CONSTRAINT_NAME = c.CONSTRAINT_NAME
             WHERE c.CONSTRAINT_SCHEMA = DATABASE() AND t.TABLE_NAME = ? AND c.CONSTRAINT_NAME = ?',
            [$table, $constraint]
        )->getRowArray();

        return $row['CHECK_CLAUSE'] ?? null;
    }

    /** @return list<array{ref_table:string,ref_column:string}> */
    private function fkRules(string $table, string $column): array
    {
        $rows = $this->db->query(
            'SELECT REFERENCED_TABLE_NAME, REFERENCED_COLUMN_NAME
             FROM information_schema.KEY_COLUMN_USAGE
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?
               AND REFERENCED_TABLE_NAME IS NOT NULL',
            [$table, $column]
        )->getResultArray();

        $out = [];
        foreach ($rows as $row) {
            $out[] = ['ref_table' => $row['REFERENCED_TABLE_NAME'], 'ref_column' => $row['REFERENCED_COLUMN_NAME']];
        }

        return $out;
    }

    private function firstUserId($db): int
    {
        $row = $db->table('users')->select('id')->orderBy('id', 'asc')->get()->getRowArray();
        if ($row !== null) {
            return (int) $row['id'];
        }
        $db->table('users')->insert([
            'username' => 'sck_' . bin2hex(random_bytes(5)), 'role' => 'user', 'active' => 1,
        ]);

        return (int) $db->insertID();
    }

    private function planRow(int $userId): array
    {
        return [
            'owner_user_id'          => $userId,
            'title'                  => 'Schema check',
            'destination_source_kind'=> 'manual',
            'destination_name'       => 'Schema check',
            'invite_code'            => 'SCK' . strtoupper(bin2hex(random_bytes(4))),
            'type'                   => 'resort',
        ];
    }
}
