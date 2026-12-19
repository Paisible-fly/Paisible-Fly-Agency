<?php
/**
 * Discussion — Message direct équipe (PfAdminChat, generated/admin-chat.json).
 * URL : https://admin.paisiblefly.com/discussion.php
 */
require_once __DIR__ . '/bootstrap.php';
pf_sub_require_login();

function pf_disc_boot(string $root): bool
{
    $file = $root . '/includes/PfAdminChat.php';
    if (!is_file($file)) {
        return false;
    }
    require_once $file;
    return class_exists('PfAdminChat', false);
}

function pf_disc_invoke(string $method, array $args)
{
    if (!method_exists('PfAdminChat', $method)) {
        return null;
    }
    $ref = new ReflectionMethod('PfAdminChat', $method);
    $need = $ref->getNumberOfRequiredParameters();
    $max = $ref->getNumberOfParameters();
    if (count($args) < $need) {
        return null;
    }
    if (count($args) > $max) {
        $args = array_slice($args, 0, $max);
    }
    return $ref->invokeArgs(null, $args);
}

function pf_disc_store(array $cfg, string $root): array
{
    if (method_exists('PfAdminChat', 'loadStore')) {
        $s = pf_disc_invoke('loadStore', array($cfg));
        if (is_array($s)) {
            return $s;
        }
    }
    if (method_exists('PfAdminChat', 'load')) {
        $s = pf_disc_invoke('load', array($cfg));
        if (is_array($s)) {
            return $s;
        }
    }
    $path = $root . '/generated/admin-chat.json';
    if (method_exists('PfAdminChat', 'storePath')) {
        try {
            $p = pf_disc_invoke('storePath', array($cfg));
            if (is_string($p) && $p !== '') {
                $path = $p;
            }
        } catch (Throwable $e) {
        }
    }
    if (!is_file($path)) {
        return array();
    }
    $raw = json_decode((string) @file_get_contents($path), true);
    return is_array($raw) ? $raw : array();
}

function pf_disc_public_url(string $url): string
{
    $url = trim($url);
    if ($url === '' || preg_match('#^(https?:|data:|blob:)#i', $url)) {
        return $url;
    }
    if ($url[0] === '/') {
        return 'https://paisiblefly.com' . $url;
    }
    return 'https://paisiblefly.com/' . ltrim($url, '/');
}

function pf_disc_norm_msg(array $m): array
{
    $type = strtolower(trim((string) ($m['type'] ?? $m['kind'] ?? 'text')));
    if ($type === '') {
        $type = 'text';
    }
    $url = (string) ($m['url'] ?? $m['file'] ?? $m['file_url'] ?? $m['audio_url'] ?? $m['src'] ?? '');
    return array(
        'id' => (string) ($m['id'] ?? ''),
        'sender_id' => (string) ($m['sender_id'] ?? $m['from'] ?? $m['uid'] ?? ''),
        'sender_name' => (string) ($m['sender_name'] ?? $m['name'] ?? $m['author'] ?? ''),
        'type' => $type,
        'text' => (string) ($m['text'] ?? $m['body'] ?? $m['content'] ?? ''),
        'url' => pf_disc_public_url($url),
        'transcript' => (string) ($m['transcript'] ?? ''),
        'created_at' => (string) ($m['created_at'] ?? $m['at'] ?? $m['time'] ?? $m['ts'] ?? ''),
        'system' => !empty($m['system']),
    );
}

function pf_disc_thread_messages(array $store, string $threadId): array
{
    $msgs = array();
    $threads = $store['threads'] ?? null;
    if (is_array($threads)) {
        foreach ($threads as $k => $t) {
            if (!is_array($t)) {
                continue;
            }
            $id = (string) ($t['id'] ?? $t['thread_id'] ?? $k);
            if ($id !== $threadId) {
                continue;
            }
            if (isset($t['messages']) && is_array($t['messages'])) {
                $msgs = $t['messages'];
            }
        }
    }
    if (!$msgs && isset($store['messages']) && is_array($store['messages'])) {
        if (isset($store['messages'][$threadId]) && is_array($store['messages'][$threadId])) {
            $msgs = $store['messages'][$threadId];
        }
    }
    if (!$msgs && isset($store[$threadId]) && is_array($store[$threadId])) {
        $block = $store[$threadId];
        if (isset($block['messages']) && is_array($block['messages'])) {
            $msgs = $block['messages'];
        } elseif (isset($block[0]) && is_array($block[0])) {
            $msgs = $block;
        }
    }
    $out = array();
    foreach ($msgs as $m) {
        if (is_array($m)) {
            $out[] = pf_disc_norm_msg($m);
        }
    }
    return $out;
}

function pf_disc_threads(array $store): array
{
    $out = array();
    $seen = array();
    $push = static function (string $id, string $title, string $preview, string $at, string $kind) use (&$out, &$seen) {
        $id = trim($id);
        if ($id === '' || isset($seen[$id])) {
            return;
        }
        $seen[$id] = true;
        if ($title === '') {
            $title = ($id === 'team') ? 'Message direct équipe' : $id;
        }
        $out[] = array(
            'id' => $id,
            'title' => $title,
            'preview' => $preview,
            'updated_at' => $at,
            'kind' => $kind !== '' ? $kind : (($id === 'team') ? 'team' : 'dm'),
        );
    };

    $threads = $store['threads'] ?? $store['inbox'] ?? null;
    if (is_array($threads)) {
        foreach ($threads as $k => $t) {
            if (!is_array($t)) {
                continue;
            }
            $id = (string) ($t['id'] ?? $t['thread_id'] ?? $k);
            $msgs = (isset($t['messages']) && is_array($t['messages'])) ? $t['messages'] : array();
            $last = (string) ($t['last'] ?? $t['preview'] ?? $t['last_text'] ?? '');
            $at = (string) ($t['updated_at'] ?? $t['updated'] ?? '');
            if ($msgs) {
                $m = end($msgs);
                if (is_array($m)) {
                    if ($last === '') {
                        $last = (string) ($m['text'] ?? $m['body'] ?? $m['transcript'] ?? '');
                    }
                    if ($at === '') {
                        $at = (string) ($m['created_at'] ?? $m['at'] ?? '');
                    }
                }
            }
            $push(
                $id,
                (string) ($t['title'] ?? $t['name'] ?? ''),
                $last,
                $at,
                (string) ($t['kind'] ?? '')
            );
        }
    }
    if (isset($store['messages']) && is_array($store['messages'])) {
        foreach ($store['messages'] as $tid => $msgs) {
            if (!is_array($msgs)) {
                continue;
            }
            $last = '';
            $at = '';
            if ($msgs) {
                $m = end($msgs);
                if (is_array($m)) {
                    $last = (string) ($m['text'] ?? $m['body'] ?? $m['transcript'] ?? '');
                    $at = (string) ($m['created_at'] ?? $m['at'] ?? '');
                }
            }
            $push((string) $tid, '', $last, $at, '');
        }
    }
    if (!isset($seen['team'])) {
        $teamMsgs = pf_disc_thread_messages($store, 'team');
        $last = '';
        $at = '';
        if ($teamMsgs) {
            $m = $teamMsgs[count($teamMsgs) - 1];
            $last = (string) ($m['text'] ?? $m['transcript'] ?? '');
            $at = (string) ($m['created_at'] ?? '');
        }
        array_unshift($out, array(
            'id' => 'team',
            'title' => 'Message direct équipe',
            'preview' => $last,
            'updated_at' => $at,
            'kind' => 'team',
        ));
    }
    usort($out, static function ($a, $b) {
        if (($a['id'] ?? '') === 'team') {
            return -1;
        }
        if (($b['id'] ?? '') === 'team') {
            return 1;
        }
        return strcmp((string) ($b['updated_at'] ?? ''), (string) ($a['updated_at'] ?? ''));
    });
    return $out;
}

function pf_disc_fallback_send(string $root, string $threadId, string $uid, string $name, string $text): array
{
    $path = $root . '/generated/admin-chat.json';
    $dir = dirname($path);
    if (!is_dir($dir)) {
        @mkdir($dir, 0755, true);
    }
    $store = array();
    if (is_file($path)) {
        $raw = json_decode((string) @file_get_contents($path), true);
        if (is_array($raw)) {
            $store = $raw;
        }
    }
    $msg = array(
        'id' => 'm' . bin2hex(random_bytes(6)),
        'thread_id' => $threadId,
        'sender_id' => $uid,
        'sender_name' => $name,
        'type' => 'text',
        'text' => $text,
        'created_at' => date('c'),
    );
    if (!isset($store['threads']) || !is_array($store['threads'])) {
        $store['threads'] = array();
    }
    $found = false;
    foreach ($store['threads'] as $i => $t) {
        if (!is_array($t)) {
            continue;
        }
        $id = (string) ($t['id'] ?? $t['thread_id'] ?? '');
        if ($id !== $threadId) {
            continue;
        }
        if (!isset($store['threads'][$i]['messages']) || !is_array($store['threads'][$i]['messages'])) {
            $store['threads'][$i]['messages'] = array();
        }
        $store['threads'][$i]['messages'][] = $msg;
        $store['threads'][$i]['updated_at'] = $msg['created_at'];
        $store['threads'][$i]['last'] = $text;
        $found = true;
        break;
    }
    if (!$found) {
        $store['threads'][] = array(
            'id' => $threadId,
            'title' => ($threadId === 'team') ? 'Message direct équipe' : $threadId,
            'kind' => ($threadId === 'team') ? 'team' : 'dm',
            'updated_at' => $msg['created_at'],
            'last' => $text,
            'messages' => array($msg),
        );
    }
    @file_put_contents($path, json_encode($store, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT), LOCK_EX);
    return $msg;
}

$ajax = (string) ($_POST['ajax'] ?? $_GET['ajax'] ?? '');
if ($ajax === 'disc_inbox' || $ajax === 'disc_send') {
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    while (ob_get_level() > 0) {
        @ob_end_clean();
    }
    $root = pf_sub_site_root();
    $cfgLocal = (isset($cfg) && is_array($cfg)) ? $cfg : array();
    $threadId = trim((string) ($_POST['thread'] ?? $_GET['thread'] ?? 'team'));
    if ($threadId === '') {
        $threadId = 'team';
    }
    $hasClass = pf_disc_boot($root);
    try {
        if ($ajax === 'disc_send') {
            $text = trim((string) ($_POST['text'] ?? ''));
            if ($text === '') {
                echo json_encode(array('success' => false, 'message' => 'Message vide.'), JSON_UNESCAPED_UNICODE);
                exit;
            }
            $uid = trim((string) ($_SESSION['pf_admin_user_id'] ?? 'admin'));
            if ($uid === '') {
                $uid = 'admin';
            }
            $name = trim((string) ($_SESSION['pf_admin_name'] ?? 'Admin'));
            if ($name === '') {
                $name = 'Admin';
            }
            $sent = null;
            if ($hasClass && method_exists('PfAdminChat', 'appendMessage')) {
                $sent = pf_disc_invoke('appendMessage', array($threadId, $uid, $name, 'text', $text, array(), $cfgLocal));
            }
            if (!is_array($sent) || empty($sent['id'])) {
                if ($hasClass) {
                    echo json_encode(array('success' => false, 'message' => 'Envoi impossible (PfAdminChat).'), JSON_UNESCAPED_UNICODE);
                    exit;
                }
                $sent = pf_disc_fallback_send($root, $threadId, $uid, $name, $text);
            }
        }
        if (!$hasClass && !is_file($root . '/generated/admin-chat.json')) {
            echo json_encode(array(
                'success' => true,
                'class' => false,
                'thread' => $threadId,
                'me' => (string) ($_SESSION['pf_admin_user_id'] ?? ''),
                'threads' => array(array(
                    'id' => 'team',
                    'title' => 'Message direct équipe',
                    'preview' => '',
                    'updated_at' => '',
                    'kind' => 'team',
                )),
                'messages' => array(),
            ), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            exit;
        }
        $store = pf_disc_store($cfgLocal, $root);
        echo json_encode(array(
            'success' => true,
            'class' => $hasClass,
            'thread' => $threadId,
            'me' => (string) ($_SESSION['pf_admin_user_id'] ?? ''),
            'threads' => pf_disc_threads($store),
            'messages' => pf_disc_thread_messages($store, $threadId),
        ), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    } catch (Throwable $e) {
        echo json_encode(array('success' => false, 'message' => $e->getMessage()), JSON_UNESCAPED_UNICODE);
    }
    exit;
}

$pageTitle = 'Discussion';
$pageSub = 'Message direct équipe';
$pageNav = 'messages';
$pageMsgChannel = 'discussion';
require __DIR__ . '/layout/header.php';
$meId = (string) ($_SESSION['pf_admin_user_id'] ?? '');
?>
<style>
.disc-wrap{max-width:1120px;margin:0 auto;padding:.15rem .1rem 1.2rem;height:calc(100vh - 7.2rem);min-height:28rem;display:flex;flex-direction:column}
.disc-app{flex:1;min-height:0;display:grid;grid-template-columns:16.5rem 1fr;background:#fff;border:1px solid #e2e8f0;border-radius:1.1rem;overflow:hidden;box-shadow:0 8px 22px rgba(15,40,80,.06)}
.disc-side{border-right:1px solid #e8eef7;display:flex;flex-direction:column;min-width:0;background:#f8fafc}
.disc-side h2{margin:0;padding:.85rem .9rem .55rem;color:#0b3d6e;font-size:.92rem;font-weight:900}
.disc-side p.hint{margin:0;padding:0 .9rem .7rem;color:#64748b;font-size:.72rem;font-weight:650}
.disc-list{flex:1;overflow:auto;min-height:0}
.disc-item{display:block;width:100%;text-align:left;border:0;background:transparent;padding:.7rem .9rem;cursor:pointer;border-bottom:1px solid #eef2f7}
.disc-item strong{display:block;color:#0b3d6e;font-size:.82rem;font-weight:850}
.disc-item span{display:block;color:#64748b;font-size:.72rem;font-weight:650;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;margin-top:.15rem}
.disc-item.is-on{background:#e8f0fb}
.disc-main{display:flex;flex-direction:column;min-width:0;min-height:0}
.disc-head{padding:.75rem 1rem;border-bottom:1px solid #e8eef7;display:flex;align-items:center;justify-content:space-between;gap:.5rem}
.disc-head h3{margin:0;color:#0b3d6e;font-size:.95rem;font-weight:900}
.disc-head button{border:1px solid #cbd5e1;background:#fff;border-radius:.6rem;padding:.35rem .7rem;font-weight:800;cursor:pointer;font-size:.75rem}
.disc-log{flex:1;overflow:auto;padding:.9rem 1rem;background:#f4f7fb}
.disc-empty{color:#94a3b8;font-weight:700;font-size:.82rem;text-align:center;padding:2rem .5rem}
.disc-bubble{max-width:78%;margin:0 0 .55rem;padding:.55rem .7rem;border-radius:.85rem;font-size:.84rem;font-weight:650;line-height:1.4;box-shadow:0 4px 12px rgba(15,40,80,.06)}
.disc-bubble .who{font-size:.68rem;font-weight:850;margin-bottom:.15rem;opacity:.85}
.disc-bubble .when{display:block;margin-top:.2rem;font-size:.65rem;font-weight:700;opacity:.65;text-align:right}
.disc-bubble.me{margin-left:auto;background:#0b3d6e;color:#fff}
.disc-bubble.them{background:#fff;color:#0f172a;border:1px solid #e2e8f0}
.disc-bubble.sys{margin:0 auto .55rem;background:#eef2ff;color:#3730a3;font-size:.78rem;text-align:center}
.disc-bubble audio{width:14rem;max-width:100%;margin-top:.25rem}
.disc-bubble img.att{max-width:14rem;border-radius:.5rem;display:block;margin-top:.25rem}
.disc-composer{display:flex;gap:.45rem;padding:.65rem .75rem;border-top:1px solid #e8eef7;background:#fff}
.disc-composer input{flex:1;min-width:0;border:1.5px solid #e2e8f0;border-radius:.7rem;padding:.55rem .8rem;font-weight:700}
.disc-composer button{border:0;background:#0b3d6e;color:#fff;border-radius:.7rem;padding:.55rem .95rem;font-weight:850;cursor:pointer}
.disc-composer button:disabled{opacity:.55;cursor:wait}
.disc-err{color:#b91c1c;font-size:.75rem;font-weight:750;padding:0 1rem .45rem}
@media (max-width:860px){
  .disc-app{grid-template-columns:1fr}
  .disc-side{display:none}
  .disc-wrap{height:auto;min-height:32rem}
  .disc-log{min-height:18rem}
}
</style>
<div class="disc-wrap">
  <div class="disc-app">
    <aside class="disc-side">
      <h2>Discussion</h2>
      <p class="hint">Fil équipe Paisible Fly</p>
      <div class="disc-list" id="disc-list"></div>
    </aside>
    <section class="disc-main">
      <div class="disc-head">
        <h3 id="disc-title">Message direct équipe</h3>
        <button type="button" id="disc-refresh">Actualiser</button>
      </div>
      <div class="disc-log" id="disc-log"><div class="disc-empty">Chargement…</div></div>
      <div class="disc-err" id="disc-err" hidden></div>
      <div class="disc-composer">
        <input type="text" id="disc-input" placeholder="Écrire un message…" autocomplete="off" />
        <button type="button" id="disc-send">Envoyer</button>
      </div>
    </section>
  </div>
</div>
<script>
(function () {
  var ME = <?= json_encode($meId, JSON_UNESCAPED_UNICODE) ?>;
  var thread = 'team';
  var busy = false;
  var pollOff = false;
  function $(id) { return document.getElementById(id); }
  function esc(s) {
    return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) {
      return ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]);
    });
  }
  function err(msg) {
    var el = $('disc-err');
    if (!el) return;
    el.hidden = !msg;
    el.textContent = msg || '';
  }
  function post(action, extra) {
    var fd = new FormData();
    fd.append('ajax', action);
    Object.keys(extra || {}).forEach(function (k) {
      fd.append(k, extra[k] == null ? '' : String(extra[k]));
    });
    return fetch('/discussion.php', { method: 'POST', body: fd, credentials: 'same-origin', cache: 'no-store' })
      .then(function (r) {
        if (r.status === 429) { pollOff = true; throw new Error('429'); }
        if (!r.ok) throw new Error('http');
        return r.json();
      });
  }
  function bodyOf(m) {
    var t = String(m.type || 'text');
    var html = '';
    if (t === 'audio' && m.url) {
      html += '<audio controls src="'+esc(m.url)+'"></audio>';
      if (m.transcript) html += '<div>'+esc(m.transcript)+'</div>';
    } else if ((t === 'image' || t === 'photo') && m.url) {
      html += '<img class="att" src="'+esc(m.url)+'" alt="" />';
      if (m.text) html += '<div>'+esc(m.text)+'</div>';
    } else if (m.url && t !== 'text') {
      html += '<a href="'+esc(m.url)+'" target="_blank" rel="noopener">Fichier</a>';
      if (m.text) html += '<div>'+esc(m.text)+'</div>';
    } else {
      html += esc(m.text || '');
    }
    return html || '—';
  }
  function paint(data) {
    var list = $('disc-list');
    var log = $('disc-log');
    var threads = (data && data.threads) || [];
    var messages = (data && data.messages) || [];
    if (list) {
      if (!threads.length) {
        list.innerHTML = '<div class="disc-empty">Aucun fil</div>';
      } else {
        list.innerHTML = threads.map(function (t) {
          var on = String(t.id) === thread ? ' is-on' : '';
          return '<button type="button" class="disc-item'+on+'" data-id="'+esc(t.id)+'"><strong>'+esc(t.title || t.id)+'</strong><span>'+esc(t.preview || '')+'</span></button>';
        }).join('');
        list.querySelectorAll('.disc-item').forEach(function (btn) {
          btn.addEventListener('click', function () {
            thread = btn.getAttribute('data-id') || 'team';
            var title = $('disc-title');
            if (title) title.textContent = btn.querySelector('strong') ? btn.querySelector('strong').textContent : 'Discussion';
            load();
          });
        });
      }
    }
    if (log) {
      if (!messages.length) {
        log.innerHTML = '<div class="disc-empty">Aucun message pour l’instant. Écrivez le premier.</div>';
      } else {
        var stick = log.scrollTop + log.clientHeight >= log.scrollHeight - 40;
        log.innerHTML = messages.map(function (m) {
          var mine = String(m.sender_id || '') !== '' && String(m.sender_id) === String(ME || data.me || '');
          var cls = m.system ? 'sys' : (mine ? 'me' : 'them');
          var who = m.system ? '' : ('<div class="who">'+esc(m.sender_name || m.sender_id || '')+'</div>');
          var when = m.created_at ? ('<span class="when">'+esc(m.created_at)+'</span>') : '';
          return '<div class="disc-bubble '+cls+'">'+who+'<div>'+bodyOf(m)+'</div>'+when+'</div>';
        }).join('');
        if (stick || true) log.scrollTop = log.scrollHeight;
      }
    }
  }
  function load() {
    if (busy) return;
    busy = true;
    post('disc_inbox', { thread: thread }).then(function (data) {
      if (!data || data.success === false) {
        err((data && data.message) || 'Chargement impossible.');
        return;
      }
      err('');
      paint(data);
    }).catch(function () {
      err('Erreur réseau.');
    }).finally(function () { busy = false; });
  }
  function send() {
    var input = $('disc-input');
    var text = String((input && input.value) || '').trim();
    if (!text || busy) return;
    busy = true;
    var btn = $('disc-send');
    if (btn) btn.disabled = true;
    post('disc_send', { thread: thread, text: text }).then(function (data) {
      if (!data || data.success === false) {
        err((data && data.message) || 'Envoi impossible.');
        return;
      }
      err('');
      if (input) input.value = '';
      paint(data);
    }).catch(function () {
      err('Erreur réseau.');
    }).finally(function () {
      busy = false;
      if (btn) btn.disabled = false;
      if (input) input.focus();
    });
  }
  if ($('disc-send')) $('disc-send').addEventListener('click', function (e) { e.preventDefault(); send(); });
  if ($('disc-input')) $('disc-input').addEventListener('keydown', function (e) {
    if (e.key === 'Enter') { e.preventDefault(); send(); }
  });
  if ($('disc-refresh')) $('disc-refresh').addEventListener('click', load);
  load();
  setInterval(function () {
    if (pollOff || busy || document.hidden) return;
    load();
  }, 90000);
})();
</script>
<?php require __DIR__ . '/layout/footer.php';
