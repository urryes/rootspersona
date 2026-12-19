<?php
if (!defined('WP_CLI') || !WP_CLI || DB_NAME!=='rp_book_validation' || wp_get_environment_type()!=='local') throw new RuntimeException('Isolated database required.');
function testdup($v,$msg){if(!$v)throw new Exception($msg);echo "PASS $msg\n";}
$g=['page'=>['a'=>0,'b'=>0,'c'=>0,'d'=>0]];
$n=['a'=>['Пётр Иванов','Peter Ivanov'],'b'=>['Петр Иванов'],'c'=>['Peter Ivanov'],'d'=>['Петр Иванов']];
$e=['a'=>['BIRT'=>['1900']],'b'=>['BIRT'=>['1 JAN 1900']],'c'=>['BIRT'=>['1900']],'d'=>['BIRT'=>['1901']]];
$p=Rootspersona_Tree_Check::duplicate_pairs($g,$n,$e,[]);
testdup(count($p)===2,'aliases and dates');
testdup(in_array(['a','b'],$p,true)&&in_array(['a','c'],$p,true),'canonical pairs');
$m=new ReflectionMethod('Rootspersona_Tree_Check','pair_key');$m->setAccessible(true);
testdup($m->invoke(null,1,'a','b')===$m->invoke(null,1,'b','a'),'order independent');
testdup($m->invoke(null,1,'a','b')!==$m->invoke(null,2,'a','b'),'tree scoped');
