<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\HelpArticle;
use App\Models\HelpTopic;
use App\Services\GenerationErrorCatalog;
use App\Services\HelpContent;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

final class HelpArticleController extends Controller
{
    public function index(Request $request)
    {
        $topic = $request->validate(['topic' => ['nullable', 'integer', 'exists:help_topics,id']])['topic'] ?? null;
        $topics = HelpTopic::orderBy('sort_order')->get();
        $articles = HelpArticle::current()->with('topic')->when($topic, fn ($q) => $q->where('help_topic_id', $topic))
            ->orderBy('help_topic_id')->orderBy('sort_order')->orderBy('id')->paginate(30)->withQueryString();

        return view('pages.admin.help.index', compact('articles', 'topics', 'topic'));
    }

    public function create()
    {
        return $this->form(new HelpArticle(['locale' => 'en', 'sort_order' => 0]));
    }

    public function edit(HelpArticle $article)
    {
        if ($article->slug === HelpArticle::RETIRED_LANGUAGE_ARTICLE) {
            return redirect()->route('admin.help.articles.index');
        }

        return $this->form($article);
    }

    public function store(Request $request)
    {
        return $this->save($request, new HelpArticle);
    }

    public function update(Request $request, HelpArticle $article)
    {
        return $this->save($request, $article);
    }

    public function preview(Request $request, HelpContent $help)
    {
        $body = $request->validate(['body' => ['nullable', 'string', 'max:25000']])['body'] ?? '';

        return response()->json(['html' => $help->html($body)]);
    }

    private function form(HelpArticle $article)
    {
        $topics = HelpTopic::orderBy('sort_order')->get();
        $related = HelpArticle::current()->when($article->exists, fn ($q) => $q->whereKeyNot($article->id))
            ->orderBy('title')->get(['id', 'title', 'locale']);
        $keys = array_keys(GenerationErrorCatalog::MESSAGES);

        return view('pages.admin.help.edit', compact('article', 'topics', 'related', 'keys'));
    }

    private function save(Request $request, HelpArticle $article)
    {
        $locale = $request->input('locale');
        $request->merge(['locale' => is_string($locale) ? strtolower(str_replace('_', '-', $locale)) : $locale]);
        $data = $request->validate([
            'help_topic_id' => ['required', 'integer', 'exists:help_topics,id'],
            'title' => ['required', 'string', 'max:200'],
            'slug' => ['required', 'string', 'max:120', Rule::notIn([HelpArticle::RETIRED_LANGUAGE_ARTICLE]), 'regex:/\A[a-z0-9]+(?:-[a-z0-9]+)*\z/',
                Rule::unique('help_articles', 'slug')->where('locale', is_string($request->input('locale')) ? $request->input('locale') : '')->ignore($article->id)],
            'locale' => ['required', 'string', 'max:16', 'regex:/\A[a-z]{2,3}(?:-[a-z0-9]{2,8})?\z/'],
            'body' => ['required', 'string', 'max:25000'],
            'sort_order' => ['required', 'integer', 'min:0', 'max:100000'],
            'published' => ['required', 'boolean'],
            'popular' => ['required', 'boolean'],
            'related_article_ids' => ['sometimes', 'array', 'max:12'],
            'related_article_ids.*' => ['required', 'integer', 'distinct', 'exists:help_articles,id', Rule::notIn([$article->id])],
            'error_keys' => ['sometimes', 'array', 'max:22'],
            'error_keys.*' => ['required', 'string', 'distinct', Rule::in(array_keys(GenerationErrorCatalog::MESSAGES))],
        ]);
        $article->fill($data + ['related_article_ids' => [], 'error_keys' => []])->save();

        return redirect()->route('admin.help.articles.edit', $article)
            ->with('success', $article->published ? 'Article saved and published.' : 'Article saved as a draft.');
    }
}
