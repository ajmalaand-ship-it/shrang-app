<?php
namespace Database\Seeders;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
class AdminSettingsSeeder extends Seeder
{
    public function run(): void
    {
        $settings = [
            ["key" => "credit_cost_song_30", "value" => "6", "cast"=>"int", "group"=>"pricing", "label"=>"Song — 30 seconds", "is_public"=>false],
            ["key" => "credit_cost_song_60", "value" => "8", "cast"=>"int", "group"=>"pricing", "label"=>"Song — 60 seconds", "is_public"=>false],
            ["key" => "credit_cost_song_180", "value" => "10", "cast"=>"int", "group"=>"pricing", "label"=>"Song — 3 minutes", "is_public"=>false],
            ["key" => "credit_cost_cover_new", "value" => "3", "cast"=>"int", "group"=>"pricing", "label"=>"New cover", "is_public"=>false],
            ["key" => "reel_daily_limit", "value" => "10", "cast"=>"int", "group"=>"pricing", "label"=>"Reels per user per day", "is_public"=>false],
            ["key" => "credit_cost_song",        "value" => "10",  "cast" => "int",  "group" => "credits", "label" => "Credits per song generation",       "is_public" => false],
            ["key" => "credit_cost_bed",         "value" => "6",   "cast" => "int",  "group" => "credits", "label" => "Credits per bed music generation",   "is_public" => false],
            ["key" => "credit_cost_upload",      "value" => "2",   "cast" => "int",  "group" => "credits", "label" => "Credits per audio upload",           "is_public" => false],
            ["key" => "credit_cost_cover",       "value" => "3",   "cast" => "int",  "group" => "credits", "label" => "Credits per cover generation",       "is_public" => false],
            ["key" => "credit_cost_reel",        "value" => "0",   "cast" => "int",  "group" => "credits", "label" => "Credits per reel generation",        "is_public" => false],
            ["key" => "free_tier_daily_song",    "value" => "2",   "cast" => "int",  "group" => "limits",  "label" => "Free tier daily song limit",         "is_public" => true],
            ["key" => "free_tier_daily_bed",     "value" => "1",   "cast" => "int",  "group" => "limits",  "label" => "Free tier daily bed music limit",    "is_public" => true],
            ["key" => "free_tier_bonus",         "value" => "20",  "cast" => "int",  "group" => "credits", "label" => "Registration bonus credits",         "is_public" => true],
            ["key" => "song_duration_seconds",   "value" => "60",  "cast" => "int",  "group" => "ai",      "label" => "Song clip duration (seconds)",       "is_public" => false],
            ["key" => "bed_duration_seconds",    "value" => "180", "cast" => "int",  "group" => "ai",      "label" => "Bed music duration (seconds)",       "is_public" => false],
            ["key" => "ai_music_provider",       "value" => "lyria","cast" => "string","group" => "ai",    "label" => "Music generation provider",          "is_public" => false],
            ["key" => "lyria_song_mode",         "value" => "pro_60",  "cast" => "string", "group" => "ai",       "label" => "Lyria song mode (generateMusic)",      "is_public" => false],
            ["key" => "lyria_bed_mode",          "value" => "pro_180", "cast" => "string", "group" => "ai",       "label" => "Lyria bed music mode (generateBed)",   "is_public" => false],
            ["key" => "maintenance_mode",        "value" => "0",   "cast" => "bool", "group" => "features","label" => "Maintenance mode",                   "is_public" => true],
            ["key" => "upload_video_enabled",    "value" => "1",   "cast" => "bool", "group" => "reels",   "label" => "Uploaded video enabled",             "is_public" => false],
            ["key" => "upload_video_max_mb",     "value" => "100", "cast" => "int",  "group" => "reels",   "label" => "Uploaded video max size (MB)",       "is_public" => false],
            ["key" => "upload_video_formats",    "value" => "mp4,mov,webm", "cast" => "string", "group" => "reels", "label" => "Uploaded video formats",      "is_public" => false],
        ];
        foreach ($settings as $setting) {
            DB::table("admin_settings")->updateOrInsert(
                ["key" => $setting["key"]],
                array_merge($setting, ["updated_at" => now()])
            );
        }
    }
}
