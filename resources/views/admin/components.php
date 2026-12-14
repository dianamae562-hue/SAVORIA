<?php
function adminHeading(string $title,string $description,?array $action=null):void{?>
<div class="admin-page-heading"><div><h2 data-admin-heading tabindex="-1"><?=h($title)?></h2><p><?=h($description)?></p></div><?php if($action):?><button type="button" data-open-drawer="<?=h($action[0])?>"><?=icon('arrow')?><?=h($action[1])?></button><?php endif;?></div>
<?php }
function adminEmpty(string $title,string $description,string $symbol='calendar'):void{?><div class="admin-empty"><span class="admin-empty-icon"><?=icon($symbol)?></span><div><h3><?=h($title)?></h3><p><?=h($description)?></p></div></div><?php }
function adminDialogStart(string $id,string $title,string $description=''):void{?><dialog class="drawer admin-dialog" id="<?=h($id)?>" aria-labelledby="<?=h($id)?>-title"><div class="drawer-header"><div><h2 id="<?=h($id)?>-title"><?=h($title)?></h2><?php if($description):?><p class="hint"><?=h($description)?></p><?php endif;?></div><button type="button" class="icon-button" data-close-drawer aria-label="Close form"><?=icon('close')?></button></div><div class="drawer-body"><?php }
function adminDialogEnd():void{?></div></dialog><?php }
function adminFormActions(string $label):void{?><p class="form-message" data-form-feedback role="status" aria-live="polite"></p><div class="admin-form-actions"><button type="button" class="secondary" data-close-drawer>Cancel</button><button type="submit"><?=h($label)?></button></div><?php }
function adminPagination(array $listing,string $noun='records'):void{
 $total=(int)$listing['total'];$page=(int)$listing['page'];$pages=(int)$listing['pages'];$size=(int)($listing['size']??15);?>
 <div class="admin-list-footer"><p class="hint"><?=$total?min($total,($page-1)*$size+1).'–'.min($total,$page*$size).' of '.$total:'0'?> <?=h($noun)?></p><?php if($pages>1):?><nav class="pagination" aria-label="<?=h(ucfirst($noun))?> pages"><?php foreach(array_values(array_unique(array_merge([$page>1?$page-1:1],range(max(1,$page-1),min($pages,$page+1)),[$page<$pages?$page+1:$pages]))) as $number):$params=$_GET;$params['page']=$number;?><a data-admin-list-link href="?<?=h(http_build_query($params))?>" <?=$number===$page?'aria-current="page"':''?> aria-label="Page <?=$number?>"><?=$number?></a><?php endforeach;?></nav><?php endif;?></div>
<?php }
function adminNotice(string $title,string $message,string $severity='warning'):void{?><div class="admin-notice <?=$severity==='warning'?'is-warning':'is-info'?>" role="status"><?=icon($severity==='warning'?'clock':'shield')?><div><strong><?=h($title)?></strong><p><?=h($message)?></p></div></div><?php }
