<?php $sortPath=$sortPath??parse_url($_SERVER['REQUEST_URI']??'/',PHP_URL_PATH); $sortExtras=$sortExtras??[]; ?>
<form class="sort-controls" method="get" action="<?=e($sortPath)?>">
  <?php foreach($sortExtras as $key=>$value):?><input type="hidden" name="<?=e($key)?>" value="<?=e((string)$value)?>"><?php endforeach;?>
  <label for="sort-field"><?=__('Urutkan berdasarkan','Sort by')?></label>
  <select id="sort-field" name="sort" onchange="this.form.requestSubmit()">
    <?php foreach($sort['choices'] as $key=>$choice):?><option value="<?=e($key)?>" <?=$sort['key']===$key?'selected':''?>><?=e($choice[0])?></option><?php endforeach;?>
  </select>
  <label for="sort-direction"><?=__('Urutan','Order')?></label>
  <select id="sort-direction" name="direction" onchange="this.form.requestSubmit()">
    <option value="ASC" <?=$sort['direction']==='ASC'?'selected':''?>><?=__('Naik (A–Z / lama–baru)','Ascending (A–Z / oldest first)')?></option>
    <option value="DESC" <?=$sort['direction']==='DESC'?'selected':''?>><?=__('Turun (Z–A / baru–lama)','Descending (Z–A / newest first)')?></option>
  </select>
  <button type="submit" class="btn ghost"><?=__('Terapkan','Apply')?></button>
</form>
