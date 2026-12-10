<?php
require __DIR__.'/../src/Core/Request.php';
require __DIR__.'/../src/Core/Response.php';
require __DIR__.'/../src/services/freshfeedback.php';
use App\Core\Request;
use App\Core\Response;
use App\Services\FreshFeedback;
$r=new Request('GET','/api/v2/feedback',[],[],[],'');
$ref=new ReflectionProperty(Response::class,'status');$ref->setAccessible(true);
if($ref->getValue(FreshFeedback::get($r))!==401 || $ref->getValue(FreshFeedback::post($r))!==401) exit(1);
$r->setAttribute('auth',['user'=>['id'=>1,'is_superadmin'=>false]]);
if($ref->getValue(FreshFeedback::post($r))!==400) exit(2);
if($ref->getValue(FreshFeedback::get($r))!==503) exit(3);
echo "Feedback auth and missing configuration tests passed\n";
