<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

final class HelpTopic extends Model
{
    public function getRouteKeyName(): string
    {
        return 'slug';
    }

    public function getTitleAttribute(string $value): string
    {
        $key = (\App\Services\LanguageService::usesTranslatedInterface() ? 'help.topics.' : 'pages.help_topics.').$this->slug.'.title';

        return \Illuminate\Support\Facades\Lang::has($key) ? __($key) : $value;
    }

    public function getShortTextAttribute(string $value): string
    {
        if ($value === 'Supported and Experimental languages, tips for clearer singing.') {
            $value = 'Available languages and tips for clearer singing.';
        }

        $key = (\App\Services\LanguageService::usesTranslatedInterface() ? 'help.topics.' : 'pages.help_topics.').$this->slug.'.summary';

        return \Illuminate\Support\Facades\Lang::has($key) ? __($key) : $value;
    }

    public function articles(): HasMany
    {
        return $this->hasMany(HelpArticle::class);
    }
}
