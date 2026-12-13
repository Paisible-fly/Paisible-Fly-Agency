<?php
/** Snippet tracker visiteurs — inclure avant </body> sur les pages publiques. */
$pfVisitorsJs = '/assets/js/pf-visitors.js?v=20260802v';
if (!empty($PF_VISITORS_JS) && is_string($PF_VISITORS_JS)) {
    $pfVisitorsJs = $PF_VISITORS_JS;
}
?>
<script src="<?= htmlspecialchars($pfVisitorsJs, ENT_QUOTES, 'UTF-8') ?>" defer></script>
