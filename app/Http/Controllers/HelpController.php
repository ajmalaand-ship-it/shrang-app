<?php

namespace App\Http\Controllers;

use App\Models\HelpArticle;
use App\Models\HelpTopic;
use App\Services\FileRetention;
use App\Services\HelpContent;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class HelpController extends Controller
{
    private const VISITOR_COOKIE = 'shrang_help_visitor';

    public function __construct(private readonly HelpContent $content) {}

    public function index(Request $request)
    {
        $helperEnabled = app(\App\Services\HelpHelperSettings::class)->options()['enabled'];
        $query = trim((string) ($request->validate(['q' => ['nullable', 'string', 'max:120']])['q'] ?? ''));
        $published = $this->content->published();
        if ($query !== '') {
            $term = '%'.strtr($query, ['!' => '!!', '%' => '!%', '_' => '!_']).'%';
            $translated = $this->content->translatedMatches($query);
            $articles = $published->where(fn ($q) => $q->whereRaw("LOWER(title) LIKE LOWER(?) ESCAPE '!'", [$term])
                ->orWhereRaw("LOWER(body) LIKE LOWER(?) ESCAPE '!'", [$term])
                ->when($translated, fn ($q) => $q->orWhere(fn ($q) => $q->where('locale', 'en')->whereIn('slug', $translated))))
                ->orderBy('sort_order')->orderBy('id')->paginate(15)->withQueryString();

            return view('pages.help.index', compact('query', 'articles', 'helperEnabled'));
        }
        $locale = (clone $published)->value('locale') ?? 'en';
        $topics = HelpTopic::withCount(['articles' => fn ($q) => $q->publicIn($locale)])->orderBy('sort_order')->get();
        $quick = (clone $published)->whereIn('slug', HelpContent::QUICK_LINKS)->get()->keyBy('slug');
        $popular = $published->where('popular', true)->orderBy('sort_order')->orderBy('id')->get();

        return view('pages.help.index', compact('query', 'topics', 'quick', 'popular', 'helperEnabled'));
    }

    public function topic(HelpTopic $topic)
    {
        $articles = $this->content->published($topic)->orderBy('sort_order')->orderBy('id')->get();

        return view('pages.help.topic', compact('topic', 'articles'));
    }

    public function article(Request $request, HelpTopic $topic, string $article)
    {
        if ($article === HelpArticle::RETIRED_LANGUAGE_ARTICLE) {
            return redirect(\App\Services\InterfaceLinks::route('help.index'), 301);
        }

        $article = $this->content->article($topic, $article);
        $visitor = $this->visitor($request);
        $vote = DB::table('help_article_votes')->where('help_article_id', $article->id)
            ->where('visitor_hash', $visitor)->value('helpful');
        $ids = $article->related_article_ids;
        $relatedById = HelpArticle::published()->whereKey($ids)->with('topic')->get()->keyBy('id');
        $related = collect($ids)->map(fn ($id) => $relatedById->get($id))->filter();
        $body = $this->content->html($this->content->body($article));
        $helperEnabled = app(\App\Services\HelpHelperSettings::class)->options()['enabled'];
        $expiryPending = $article->slug === 'file-retention' && ! app(FileRetention::class)->options()['enabled'];

        return view('pages.help.article', compact('topic', 'article', 'vote', 'related', 'body', 'expiryPending', 'helperEnabled'));
    }

    public function vote(Request $request, HelpTopic $topic, string $article)
    {
        $article = $this->content->article($topic, $article);
        $helpful = (bool) $request->validate(['helpful' => ['required', 'boolean']])['helpful'];
        $visitor = $this->visitor($request);
        DB::transaction(function () use ($article, $helpful, $visitor): void {
            $inserted = DB::table('help_article_votes')->insertOrIgnore([
                'help_article_id' => $article->id, 'visitor_hash' => $visitor, 'helpful' => $helpful,
            ]);
            if ($inserted) {
                HelpArticle::whereKey($article->id)->toBase()->increment($helpful ? 'helpful_yes' : 'helpful_no');
            }
        });

        return redirect()->to($article->publicUrl().'#helpful');
    }

    public function error(Request $request, string $key)
    {
        $article = $this->content->forError($key, $request->query('output') === 'cover' ? 'cover' : null);

        return $article ? redirect()->to($article->publicUrl()) : redirect()->to(\App\Services\InterfaceLinks::route('help.index'));
    }

    private function visitor(Request $request): string
    {
        $token = $request->cookie(self::VISITOR_COOKIE);
        if (! is_string($token) || ! Str::isUuid($token)) {
            $token = $request->session()->get('help_voter') ?? (string) Str::uuid();
            $request->session()->put('help_voter', $token);
            Cookie::queue(cookie(self::VISITOR_COOKIE, $token, 60 * 24 * 365, '/help', null, $request->isSecure(), true, false, 'lax'));
        }

        return hash_hmac('sha256', $token, (string) config('app.key'));
    }
}
