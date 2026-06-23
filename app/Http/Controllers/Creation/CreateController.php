<?php
namespace App\Http\Controllers\Creation;
use App\Http\Controllers\Controller;
use App\Services\AdminSettingsService;
use Illuminate\View\View;
class CreateController extends Controller
{
    public function index(AdminSettingsService $settings): View
    {
        return view("pages.create.index", [
            "songCost"  => $settings->creditCost("song"),
            "bedCost"   => $settings->creditCost("bed"),
            "lyricsMax" => $settings->lyricsMaxChars(),
        ]);
    }
}
