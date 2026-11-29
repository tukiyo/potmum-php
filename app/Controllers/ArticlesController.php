<?php
declare(strict_types=1);

namespace Potmum\Controllers;

use Potmum\Core\Config;
use Potmum\Core\Markdown;
use Potmum\Core\Response;
use Potmum\Core\Session;
use Potmum\Models\Article;
use Potmum\Models\Comment;
use Potmum\Models\Like;
use Potmum\Models\Revision;
use Potmum\Models\Stock;
use Potmum\Models\User;
use Potmum\Services\ArticleBuilder;
use Potmum\Services\NotificationService;
use Potmum\Services\UnusedImageService;

class ArticlesController extends BaseController
{
    public function index(array $params): never
    {
        $this->enforcePrivateMode();
        $user = User::findByName((string)($params['name'] ?? ''));
        if ($user === null) {
            $this->renderError(404, 'Not Found');
        }
        Response::redirect('/@' . rawurlencode($user['name']));
    }

    public function newForm(array $params): never
    {
        $this->requireLogin();
        $user = $this->findOwnerOrFail((string)($params['name'] ?? ''));

        $this->render('articles/new', [
            'pageTitle' => '記事の新規作成',
            'fullMode' => true,
            'article' => [
                'id' => null,
                'title' => '',
                'tags_text' => '',
                'body' => '',
                'publish_type' => Article::PUBLISH_PUBLIC,
                'publish_type_str' => 'public_item',
                'published_at' => null,
                'user_name' => $user['name'],
            ],
        ]);
    }

    public function create(array $params): never
    {
        $this->requireLogin();
        $this->findOwnerOrFail((string)($params['name'] ?? ''));

        $isAutosave = ((int)$this->request->input('autosave', 0)) === 1;
        $body = (string)$this->request->input('body', '');

        $builder = new ArticleBuilder();
        $saved = $builder->save(null, [
            'user_id' => (int)$this->currentUser['id'],
            'title' => (string)$this->request->input('title', ''),
            'tags_text' => (string)$this->request->input('tags_text', ''),
            'body' => $body,
            'note' => (string)$this->request->input('note', ''),
            'publish_type' => (string)$this->request->input('publish_type', 'public_item'),
            'autosave' => $isAutosave,
        ]);

        if ($saved === null) {
            Response::json(['errors' => $builder->errors], 400, implode("\n", $builder->errors));
        }

        $deletedUnused = 0;
        if (!$isAutosave) {
            $deletedUnused = $this->cleanupUnusedSessionImages([], $body);
            if ((int)$saved['publish_type'] === Article::PUBLISH_PUBLIC) {
                NotificationService::notifyArticlePublished($saved, (string)$this->currentUser['name']);
            }
        }

        $payload = $this->serializeArticle($saved);
        $payload['deleted_unused_images'] = $deletedUnused;
        Response::json($payload, 200);
    }

    public function show(array $params): never
    {
        $this->enforcePrivateMode();
        $user = User::findByName((string)($params['name'] ?? ''));
        if ($user === null) {
            $this->renderError(404, 'Not Found');
        }
        $article = Article::findByUserAndId((int)$user['id'], (string)($params['id'] ?? ''));
        if ($article === null) {
            $this->renderError(404, 'Not Found');
        }

        // Drafts are only visible to the owner (redirect to edit)
        if (empty($article['published_at']) || (int)$article['publish_type'] === Article::PUBLISH_DRAFT) {
            if ($this->currentUser === null || (int)$this->currentUser['id'] !== (int)$user['id']) {
                $this->renderError(403, 'Forbidden');
            }
            Response::redirect('/@' . rawurlencode($user['name']) . '/items/' . rawurlencode($article['id']) . '/edit');
        }

        $revision = !empty($article['newest_revision_id'])
            ? Revision::find((int)$article['newest_revision_id'])
            : null;
        $body = (string)($revision['body'] ?? '');

        // View counter with session deduplication (matching potmum-ruby)
        $visited = (array)Session::get('visited_list', []);
        if (!in_array($article['id'], $visited, true)) {
            Article::incrementViewCount((string)$article['id']);
            $article['view_count'] = (int)$article['view_count'] + 1;
            array_unshift($visited, (string)$article['id']);
            Session::set('visited_list', array_slice(array_values(array_unique($visited)), 0, 50));
        }

        if ($this->request->isMd()) {
            Response::markdown($article['title'] . "\n" . $body);
        }

        $rendered = Markdown::render($body);

        if ($this->request->isJson()) {
            $data = $this->serializeArticle($article, $body, $rendered['html']);
            Response::json($data);
        }

        $revisionsCount = count(Revision::publishedForArticle((string)$article['id']));
        $comments = Comment::forArticle((string)$article['id']);
        $popularArticles = Article::popularByUser((int)$user['id'], 5);
        $isLiked = $this->currentUser !== null && Like::exists((int)$this->currentUser['id'], (string)$article['id']);
        $isStocked = $this->currentUser !== null && Stock::exists((int)$this->currentUser['id'], (string)$article['id']);

        $this->render('articles/show', [
            'pageTitle' => (string)$article['title'],
            'article' => $article,
            'author' => $user,
            'markdownHtml' => $rendered['html'],
            'tocHtml' => $rendered['toc'],
            'revisionsCount' => $revisionsCount,
            'comments' => $comments,
            'popularArticles' => $popularArticles,
            'isLiked' => $isLiked,
            'isStocked' => $isStocked,
        ]);
    }

    public function edit(array $params): never
    {
        $this->requireLogin();
        $user = $this->findOwnerOrFail((string)($params['name'] ?? ''));
        $article = Article::findByUserAndId((int)$user['id'], (string)($params['id'] ?? ''));
        if ($article === null) {
            $this->renderError(404, 'Not Found');
        }

        $revision = !empty($article['newest_revision_id'])
            ? Revision::find((int)$article['newest_revision_id'])
            : null;
        $tagsText = implode(' ', array_map(static fn(array $t): string => (string)$t['content'], $article['tags'] ?? []));

        $this->render('articles/edit', [
            'pageTitle' => $article['title'] . ' の編集',
            'fullMode' => true,
            'article' => [
                'id' => $article['id'],
                'title' => (string)$article['title'],
                'tags_text' => $tagsText,
                'body' => (string)($revision['body'] ?? ''),
                'publish_type' => (int)$article['publish_type'],
                'publish_type_str' => Article::publishTypeToString((int)$article['publish_type']),
                'published_at' => $article['published_at'],
                'user_name' => $user['name'],
            ],
        ]);
    }

    public function update(array $params): never
    {
        $this->requireLogin();
        $user = $this->findOwnerOrFail((string)($params['name'] ?? ''));
        $article = Article::findByUserAndId((int)$user['id'], (string)($params['id'] ?? ''));
        if ($article === null) {
            $this->renderError(404, 'Not Found');
        }

        $isAutosave = ((int)$this->request->input('autosave', 0)) === 1;
        $body = (string)$this->request->input('body', '');
        $wasPublished = !empty($article['published_at']);

        // Before explicit save/publish of a draft, capture any previously referenced draft images
        $prevDraftImages = (!$isAutosave && !$wasPublished)
            ? UnusedImageService::collectArticleImageFilenames((string)$article['id'])
            : [];

        $builder = new ArticleBuilder();
        $saved = $builder->save($article, [
            'user_id' => (int)$this->currentUser['id'],
            'title' => (string)$this->request->input('title', ''),
            'tags_text' => (string)$this->request->input('tags_text', ''),
            'body' => $body,
            'note' => (string)$this->request->input('note', ''),
            'publish_type' => (string)$this->request->input('publish_type', Article::publishTypeToString((int)$article['publish_type'])),
            'autosave' => $isAutosave,
        ]);

        if ($saved === null) {
            Response::json(['errors' => $builder->errors], 400, implode("\n", $builder->errors));
        }

        $deletedUnused = 0;
        if (!$isAutosave) {
            $deletedUnused = $this->cleanupUnusedSessionImages($prevDraftImages, $body);
            if (!$wasPublished && (int)$saved['publish_type'] === Article::PUBLISH_PUBLIC) {
                NotificationService::notifyArticlePublished($saved, (string)$this->currentUser['name']);
            }
        }

        $payload = $this->serializeArticle($saved);
        $payload['deleted_unused_images'] = $deletedUnused;
        Response::json($payload, 200);
    }

    public function destroy(array $params): never
    {
        $this->requireLogin();
        $user = $this->findOwnerOrFail((string)($params['name'] ?? ''));
        $article = Article::findByUserAndId((int)$user['id'], (string)($params['id'] ?? ''));
        if ($article === null) {
            $this->renderError(404, 'Not Found');
        }

        $referencedImages = UnusedImageService::collectArticleImageFilenames((string)$article['id']);
        Article::delete((string)$article['id']);

        $cleanup = UnusedImageService::deleteUnusedByFilenames($referencedImages);
        $msg = '記事を削除しました。';
        if ($cleanup['deleted_count'] > 0) {
            $msg .= "（この記事のみで使用されていた画像 {$cleanup['deleted_count']} 件も自動削除しました）";
        }
        Session::flash('success', $msg);
        Response::redirect('/@' . rawurlencode($user['name']));
    }

    public function preview(): never
    {
        $this->requireLogin();
        $body = (string)$this->request->input('body', '');
        if ($body === '') {
            Response::json(['markdown_html' => '']);
        }
        $rendered = Markdown::render($body);
        Response::json([
            'markdown_html' => $rendered['html'],
            'toc_html' => $rendered['toc'],
        ]);
    }

    private function findOwnerOrFail(string $name): array
    {
        $user = User::findByName($name);
        if ($user === null) {
            $this->renderError(404, 'Not Found');
        }
        if ($this->currentUser === null || (int)$this->currentUser['id'] !== (int)$user['id']) {
            $this->renderError(403, 'Forbidden');
        }
        return $user;
    }

    private function cleanupUnusedSessionImages(array $prevDraftImages, string $finalBody): int
    {
        $rawUploaded = (string)$this->request->input('uploaded_images', '');
        $sessionImages = [];
        if ($rawUploaded !== '') {
            $decoded = json_decode($rawUploaded, true);
            if (is_array($decoded)) {
                foreach ($decoded as $entry) {
                    $base = basename(trim((string)$entry));
                    if ($base !== '') {
                        $sessionImages[] = $base;
                    }
                }
            }
        }

        $candidates = array_values(array_unique(array_merge($prevDraftImages, $sessionImages)));
        if (empty($candidates)) {
            return 0;
        }

        $usedInFinal = array_flip(UnusedImageService::extractFilenamesFromText($finalBody));
        $unusedCandidates = [];
        foreach ($candidates as $fname) {
            if (!isset($usedInFinal[$fname])) {
                $unusedCandidates[] = $fname;
            }
        }

        if (empty($unusedCandidates)) {
            return 0;
        }

        $res = UnusedImageService::deleteUnusedByFilenames($unusedCandidates, (int)$this->currentUser['id']);
        return (int)$res['deleted_count'];
    }

    private function serializeArticle(array $article, ?string $body = null, ?string $markdownHtml = null): array
    {
        $baseItemUrl = Config::url('/@' . rawurlencode((string)$article['user_name']) . '/items/' . rawurlencode((string)$article['id']));
        return [
            'id' => (string)$article['id'],
            'title' => (string)$article['title'],
            'publish_type' => Article::publishTypeToString((int)$article['publish_type']),
            'url' => $baseItemUrl,
            'edit_url' => $baseItemUrl . '/edit',
            'update_url' => $baseItemUrl . '.json',
            'saved_at' => date('H:i:s'),
            'view_count' => (int)$article['view_count'],
            'comment_count' => (int)$article['comment_count'],
            'stock_count' => (int)$article['stock_count'],
            'like_count' => (int)$article['like_count'],
            'body' => $body,
            'markdown_html' => $markdownHtml,
        ];
    }
}
