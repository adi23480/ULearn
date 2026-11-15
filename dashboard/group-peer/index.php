<?php
declare(strict_types=1);
require_once __DIR__ . '/common.php';
$user=qa_require_user();$pdo=db();
try {
    $tableCheck=$pdo->query("SHOW TABLES LIKE 'qa_questions'");
    if (!$tableCheck->fetchColumn()) {
        qa_header('Setup required');
        echo '<section class="panel"><span class="tag">Setup required</span><h3>Group Peer &amp; Q&amp;A is almost ready</h3><p>The Q&amp;A database tables have not been installed in the database configured for ULearn. Import <code>database/migrations/004_qa_tables.sql</code> into the active database using phpMyAdmin, then reload this page.</p><p class="muted">This only creates the Q&amp;A tables. Do not import or replace your entire database.</p><a class="btn" href="'.e(url('dashboard/index.php')).'">Back to dashboard</a></section>';
        qa_footer(); exit;
    }
} catch (PDOException $setupError) {
    error_log('ULearn Q&A setup check failed: '.$setupError->getMessage());
    http_response_code(503);
    qa_header('Database unavailable');
    echo '<section class="panel"><h3>Unable to connect to the Q&amp;A database</h3><p>Please check the database configuration and MySQL service, then refresh.</p></section>';
    qa_footer(); exit;
}

$search=trim((string)($_GET['q']??''));$filter=(string)($_GET['status']??'all');$sort=(string)($_GET['sort']??'newest');
$where=[];$params=[];
$mine=isset($_GET['mine']) && $_GET['mine']==='1';
if ($mine) { $where[]='q.user_id=?'; $params[]=(int)$user['id']; }
if($search!==''){$where[]='(q.title LIKE ? OR q.description LIKE ? OR q.code_snippet LIKE ?)';$like='%'.$search.'%';array_push($params,$like,$like,$like);}
if($filter==='unanswered')$where[]='NOT EXISTS (SELECT 1 FROM qa_answers a WHERE a.question_id=q.id)';
if($filter==='solved')$where[]='q.is_solved=1';
$order=match($sort){'votes'=>'votes DESC, q.created_at DESC','oldest'=>'q.created_at ASC',default=>'q.created_at DESC'};
$sql='SELECT q.*,u.full_name,(SELECT COUNT(*) FROM qa_answers a WHERE a.question_id=q.id) answer_count,(SELECT COALESCE(SUM(v.vote_value),0) FROM qa_votes v WHERE v.question_id=q.id) votes,(SELECT vote_value FROM qa_votes v WHERE v.question_id=q.id AND v.user_id=?) my_vote FROM qa_questions q JOIN users u ON u.id=q.user_id'.($where?' WHERE '.implode(' AND ',$where):'')." ORDER BY {$order}";
$st=$pdo->prepare($sql);$st->execute(array_merge([(int)$user['id']],$params));$questions=$st->fetchAll();
qa_header('Questions');
?>
<?php if (!$mine): ?>
<section class="qa-hero" aria-labelledby="qaHeroTitle">
    <div class="qa-hero-copy">
        <div class="qa-hero-kicker">Group Peer &amp; Q&amp;A</div>
        <h1 id="qaHeroTitle">Group Peer &amp; <span>Q&amp;A</span></h1>
        <p>Connect with students and discuss difficult topics.<br>Ask questions, share knowledge and learn together.</p>
        <a class="qa-hero-cta" href="<?= e(url('dashboard/group-peer/ask.php')) ?>">
            <span aria-hidden="true">◯</span> Ask a Question <span aria-hidden="true">→</span>
        </a>
    </div>
    <div class="qa-hero-art" aria-hidden="true">
        <span class="qa-hero-orbit"></span>
        <span class="qa-hero-orbit second"></span>
        <span class="qa-bubble q">Q</span>
        <span class="qa-bubble a">A</span>
    </div>
</section>
<?php endif; ?>
<div class="actions"><h2 style="margin:0 auto 0 0;font-size:1.5rem;letter-spacing:-.04em"><?= $mine ? 'My Questions' : 'Community Questions' ?></h2></div>
<form class="panel" method="get"><?php if($mine): ?><input type="hidden" name="mine" value="1"><?php endif; ?><label>Search</label><input name="q" value="<?= e($search) ?>" placeholder="Search questions..."><div class="actions"><select name="status"><option value="all" <?= $filter==='all'?'selected':'' ?>>All questions</option><option value="unanswered" <?= $filter==='unanswered'?'selected':'' ?>>Unanswered</option><option value="solved" <?= $filter==='solved'?'selected':'' ?>>Solved</option></select><select name="sort"><option value="newest" <?= $sort==='newest'?'selected':'' ?>>Newest</option><option value="oldest" <?= $sort==='oldest'?'selected':'' ?>>Oldest</option><option value="votes" <?= $sort==='votes'?'selected':'' ?>>Most votes</option></select><button>Apply</button></div></form>
<?php if(!$questions): ?><div class="panel"><?= $mine ? 'You have not posted any matching questions yet.' : 'No questions found.' ?></div><?php endif; foreach($questions as $q): ?><article class="item"><div class="muted"><?= e($q['full_name']) ?> · <?= e($q['created_at']) ?></div><h3><a href="<?= e(url('dashboard/group-peer/view.php?id='.(int)$q['id'])) ?>"><?= e($q['title']) ?></a></h3><p><?= e(mb_strimwidth((string)$q['description'],0,240,'…','UTF-8')) ?></p><div class="actions"><span class="tag"><?= (int)$q['votes'] ?> votes</span><span class="tag"><?= (int)$q['answer_count'] ?> answers</span><?= $q['is_solved']?'<span class="tag">Solved</span>':'' ?><a class="btn qa-answer-cta" href="<?= e(url('dashboard/group-peer/view.php?id='.(int)$q['id'].'#qa-answer-form')) ?>"><?= (int)$q['answer_count'] > 0 ? 'View &amp; answer' : 'Write an answer' ?> <span aria-hidden="true">→</span></a></div></article><?php endforeach; qa_footer();
