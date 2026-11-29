<?php

declare(strict_types=1);

// Run against a fresh disposable PostgreSQL 17 cluster bound to loopback.
$port = filter_var(getenv('DOCTOR_MEDIA_TEST_PORT'), FILTER_VALIDATE_INT);
if (PHP_SAPI !== 'cli' || !$port || $port < 1024) {
    throw new RuntimeException('Set DOCTOR_MEDIA_TEST_PORT for a fresh loopback test cluster.');
}
$db = pg_connect("host=127.0.0.1 port={$port} dbname=postgres user=postgres connect_timeout=3");
if ($db === false) {
    throw new RuntimeException('Could not connect to the disposable cluster.');
}
$root = dirname(__DIR__);

function sql(string $query, array $parameters = []): PgSql\Result
{
    global $db;
    $result = $parameters === [] ? @pg_query($db, $query) : @pg_query_params($db, $query, $parameters);
    if ($result === false) {
        throw new RuntimeException(pg_last_error($db));
    }
    return $result;
}

function scalar(string $query, array $parameters = []): ?string
{
    $row = pg_fetch_row(sql($query, $parameters));
    return $row === false ? null : ($row[0] ?? null);
}

function check(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

function denial(callable $operation, string $message): void
{
    sql('savepoint denied');
    try {
        $operation();
    } catch (RuntimeException $error) {
        sql('rollback to denied');
        sql('release denied');
        check(str_contains($error->getMessage(), $message), $error->getMessage());
        return;
    }
    throw new RuntimeException('Expected rejection: ' . $message);
}

function uuid(int $id): string
{
    return sprintf('00000000-0000-4000-8000-%012d', $id);
}

function worker(string $call, array $parameters = []): ?string
{
    sql('set local role doctor_media_worker');
    $result = scalar('select doctor_media_private.' . $call, $parameters);
    sql('reset role');
    return $result;
}

function json(array $data): string
{
    return json_encode($data, JSON_THROW_ON_ERROR);
}

function stage(int $operation, int $ordinal, string $digest): array
{
    $arguments = [uuid($operation), uuid(1), uuid(11), $ordinal];
    $slot = json_decode(worker('begin_upload($1,$2,$3,$4)', $arguments), true, 512, JSON_THROW_ON_ERROR);
    // Metadata shim only. Production uploads must use the Storage API.
    sql('insert into storage.objects(bucket_id,name,metadata) values ($1,$2,$3)', [
        $slot['bucket'], $slot['key'], json(['mimetype' => $slot['mime'], 'size' => $slot['bytes']]),
    ]);
    worker('finish_upload($1,$2,$3,$4,$5)', [...$arguments, $digest]);
    return $slot;
}

check(scalar("select to_regnamespace('auth') is null and not exists (select 1 from pg_roles where rolname in ('anon','authenticated','service_role'))") === 't',
    'Expected a fresh disposable cluster. No migrations were run.');
sql(<<<'SQL'
create role anon nologin;
create role authenticated nologin;
create role service_role nologin bypassrls;
create schema extensions;
create schema auth;
create schema storage;
grant usage on schema auth, storage to anon, authenticated, service_role;
create table auth.users(id uuid primary key, email text unique, raw_app_meta_data jsonb not null default '{}');
create table auth.sessions(id uuid primary key, user_id uuid references auth.users(id), created_at timestamptz,
    updated_at timestamptz, not_after timestamptz);
create function auth.uid() returns uuid language sql stable as $$
    select coalesce(nullif(current_setting('request.jwt.claim.sub',true),''),
        nullif(current_setting('request.jwt.claims',true),'')::jsonb->>'sub')::uuid
$$;
create function auth.jwt() returns jsonb language sql stable as $$
    select coalesce(nullif(current_setting('request.jwt.claim',true),''),nullif(current_setting('request.jwt.claims',true),''),'{}')::jsonb
$$;
create table storage.buckets(id text primary key, name text not null, public boolean default false,
    file_size_limit bigint, allowed_mime_types text[]);
create table storage.objects(id uuid primary key default gen_random_uuid(), bucket_id text references storage.buckets(id),
    name text not null, owner_id text, metadata jsonb, unique (bucket_id,name));
alter table storage.objects enable row level security;
grant select,insert,update,delete on storage.objects to anon,authenticated;
SQL);
foreach (glob($root . '/supabase/migrations/*.sql') as $migration) {
    sql(file_get_contents($migration));
}
echo "PASS migration chain on PostgreSQL " . scalar('show server_version') . ".\n";

// Reproduce the inspected Storage drift in this disposable cluster only.
sql(<<<'SQL'
drop policy doctor_object_anon_boundary on storage.objects;
drop policy doctor_object_read_boundary on storage.objects;
drop policy doctor_object_read on storage.objects;
drop policy doctor_object_insert_boundary on storage.objects;
drop policy doctor_object_update_boundary on storage.objects;
drop policy doctor_object_delete_boundary on storage.objects;
create policy doctor_object_read_boundary on storage.objects as restrictive for select to authenticated using (true);
create policy doctors_upload_own_picture on storage.objects for insert to authenticated with check (true);
SQL);
sql(file_get_contents($root . '/supabase/repairs/restore-doctor-storage-policies.sql'));
check(scalar("select count(*)=6 and count(*) filter (where policyname='doctors_upload_own_picture')=0
    from pg_policies where schemaname='storage' and tablename='objects'") === 't', 'Storage policy repair failed.');
check(scalar("select strpos(prosrc,'profile_picture_path')=0 from pg_proc
    where oid='public.update_doctor_profile(integer,jsonb)'::regprocedure") === 't', 'Generic RPC still allows picture mutation.');
echo "PASS Storage policy drift repair.\n";

check(scalar("select not has_table_privilege('doctor_media_worker','doctor_media_private.objects','select')
 and not has_table_privilege('doctor_media_worker','public.doctor_profiles','update')
 and not has_function_privilege('doctor_media_worker','doctor_internal.replace_validated_doctor_picture(integer,uuid,text,bigint)','execute')
 and not has_function_privilege('doctor_media_worker','doctor_media_private.set_actor(uuid,uuid)','execute')
 and not has_function_privilege('anon','doctor_media_private.next_cleanup()','execute')
 and not has_function_privilege('authenticated','doctor_media_private.next_cleanup()','execute')
 and not has_function_privilege('service_role','doctor_media_private.next_cleanup()','execute')
 and has_function_privilege('doctor_media_worker','doctor_media_private.next_cleanup()','execute')") === 't', 'Unexpected grants.');

sql('begin');
foreach ([1 => 'doctor', 2 => 'doctor', 3 => 'admin', 4 => 'patient'] as $number => $role) {
    sql('insert into auth.users(id) values ($1)', [uuid($number)]);
    sql('insert into auth.sessions(id,user_id,created_at) values ($1,$2,now())', [uuid(10 + $number),uuid($number)]);
    sql('insert into public.user_accounts(id,role) values ($1,$2)', [uuid($number),$role]);
    if ($role === 'doctor') {
        sql('insert into public.doctor_profiles(id,account_id,full_name,registration_number) values ($1,$2,$3,$4)',
            [uuid(20 + $number),uuid($number),'Fixture Doctor','REG-' . $number]);
    }
}
$digest = str_repeat('a', 64);
$picture = json([['mime' => 'image/png', 'bytes' => 64, 'digest' => $digest]]);
$files = fn (int $count): string => json(array_fill(0, $count, ['mime' => 'application/pdf', 'bytes' => 128, 'digest' => $digest]));
$reserve = fn (int $op, string $kind, int $version, string $proposal, string $manifest): ?string =>
    worker('reserve($1,$2,$3,$4,$5,$6,$7)', [uuid($op),uuid(1),uuid(11),$kind,$version,$proposal,$manifest]);
$commit = fn (int $op, string $proposal): ?string =>
    worker('commit_operation($1,$2,$3,$4)', [uuid($op),uuid(1),uuid(11),$proposal]);

$reserve(31,'picture',1,'null',$picture);
denial(fn () => worker('begin_upload($1,$2,$3,$4)', [uuid(31),uuid(2),uuid(12),1]), 'not authorised');
denial(fn () => worker('begin_upload($1,$2,$3,$4)', [uuid(31),uuid(1),uuid(12),1]), 'not authorised');
sql("insert into auth.sessions(id,user_id,created_at) values ($1,$2,now()+interval '1 minute')", [uuid(15),uuid(1)]);
sql("update public.user_accounts set password_session_floor=now()+interval '30 seconds' where id=$1", [uuid(1)]);
sql("select set_config('request.jwt.claim',$1,true)", [json(['sub'=>uuid(1),'session_id'=>uuid(15)])]);
denial(fn () => worker('operation_result($1,$2,$3)', [uuid(31),uuid(1),uuid(11)]), 'not authorised');
sql("select set_config('request.jwt.claim','',true)");
sql('update public.user_accounts set password_session_floor=null where id=$1', [uuid(1)]);
denial(fn () => $commit(31,'null'), 'Staged media is incomplete');
$first = stage(31,1,$digest);
$result = $commit(31,'null');
check($commit(31,'null') === $result && $reserve(31,'picture',1,'null',$picture) === $result, 'Retry did not replay commit.');
check(worker('operation_result($1,$2,$3)', [uuid(31),uuid(1),uuid(11)]) === $result, 'Lost response reconciliation failed.');
denial(fn () => worker('operation_result($1,$2,$3)', [uuid(31),uuid(2),uuid(12)]), 'not authorised');
denial(fn () => $reserve(31,'picture',2,'null',$picture), 'different intent');
check(scalar('select profile_picture_path from public.doctor_profiles where id=$1', [uuid(21)]) === $first['key'], 'Picture not linked.');

$reserve(32,'picture',2,'null',$picture);
$replacement = stage(32,1,$digest);
$reserve(33,'remove_picture',2,'null','[]');
$commit(32,'null');
denial(fn () => $commit(33,'null'), 'Stale profile');
check(scalar('select profile_picture_path from public.doctor_profiles where id=$1', [uuid(21)]) === $replacement['key'], 'Failed stale operation changed the picture.');
$reserve(34,'remove_picture',3,'null','[]');
$commit(34,'null');
check(scalar('select profile_picture_path is null from public.doctor_profiles where id=$1', [uuid(21)]) === 't', 'Picture not removed.');

foreach ([1 => 'full_name', 2 => 'designation', 3 => 'registration_number'] as $count => $field) {
    $operation = 40 + $count;
    $proposal = json(['field' => $field, 'proposed' => "Updated {$field}", 'reason' => 'Fixture']);
    $reserve($operation,'correction',4,$proposal,$files($count));
    for ($slot = 1; $slot <= $count; $slot++) {
        stage($operation,$slot,$digest);
    }
    $outcome = json_decode($commit($operation,$proposal), true, 512, JSON_THROW_ON_ERROR);
    check(scalar('select jsonb_array_length(supporting_documents) from public.profile_correction_requests where id=$1',
        [$outcome['request_id']]) === (string) $count, 'Evidence was not linked.');
}

$broken = json(['field' => 'specialisations', 'proposed' => ['Clinical medicine'], 'reason' => 'Fixture']);
denial(fn () => $reserve(46,'correction',4,$broken,$files(4)), 'Invalid evidence operation');
$duplicate = json(['field' => 'full_name', 'proposed' => 'Another name', 'reason' => 'Fixture']);
$reserve(47,'correction',4,$duplicate,$files(1));
stage(47,1,$digest);
denial(fn () => $commit(47,$duplicate), 'correction_pending');
$reserve(48,'correction',4,$broken,$files(1));
stage(48,1,$digest);
sql("update public.user_accounts set status='inactive' where id=$1", [uuid(1)]);
denial(fn () => $commit(48,$broken), 'not authorised');
sql("update public.user_accounts set status='active' where id=$1", [uuid(1)]);
$reserve(44,'correction',4,$broken,$files(1));
$lost = stage(44,1,$digest);
sql('update storage.objects set metadata=$1 where name=$2', [json(['mimetype' => 'application/pdf','size' => 1]),$lost['key']]);
denial(fn () => $commit(44,$broken), 'Invalid evidence');
check(scalar("select count(*) from public.profile_correction_requests where field_name='specialisations'") === '0', 'Incomplete correction survived.');
check(scalar("select count(*) from public.audit_logs where action='correction_submitted'") === '3', 'Rolled-back audit event survived.');

sql("select set_config('request.jwt.claims',$1,true)", [json(['sub'=>uuid(1),'session_id'=>uuid(11)])]);
sql('set local role authenticated');
check(scalar("select count(*) from storage.objects where bucket_id='profile-correction-documents'") === '6', 'Doctor evidence reads incorrect.');
scalar("select public.submit_doctor_profile_correction('qualifications',\$1,'Fixture without evidence',4)",
    [json([['title' => 'MBBS', 'institution' => 'University']])]);
sql('reset role');
sql("select set_config('request.jwt.claims',$1,true)", [json(['sub'=>uuid(2),'session_id'=>uuid(12)])]);
sql('set local role authenticated');
check(scalar("select count(*) from storage.objects where bucket_id='profile-correction-documents'") === '0', 'Cross-Doctor evidence read allowed.');
sql('reset role');
sql("select set_config('request.jwt.claims',$1,true)", [json(['sub'=>uuid(4),'session_id'=>uuid(14)])]);
sql('set local role authenticated');
check(scalar("select count(*) from storage.objects where bucket_id='profile-correction-documents'") === '0', 'Patient evidence read allowed.');
sql('reset role');

sql("update doctor_media_private.operations set expires_at=clock_timestamp()-interval '3 minutes' where id=$1", [uuid(44)]);
worker('expire_operations()');
check(scalar("select state from doctor_media_private.objects where object_key=$1", [$lost['key']]) === 'retired', 'Expired staged file was not queued.');
$linked = scalar("select object_key from doctor_media_private.objects where bucket='profile-correction-documents' and state='linked' limit 1");
denial(fn () => worker('finish_cleanup($1,$2,true)', ['profile-correction-documents',$linked]), 'still linked');
$candidate = json_decode(worker('next_cleanup()'), true, 512, JSON_THROW_ON_ERROR);
worker('finish_cleanup($1,$2,false)', [$candidate['bucket'],$candidate['key']]);
check(scalar('select state from doctor_media_private.objects where bucket=$1 and object_key=$2',
    [$candidate['bucket'],$candidate['key']]) === 'retired', 'Deletion failure was not queued again.');
check(scalar("select count(*) from public.audit_logs where action='picture_changed'") === '3', 'Picture audits incorrect.');
check(scalar("select count(*) from public.audit_logs where action='correction_evidence_attached'") === '3', 'Evidence audits incorrect.');
sql('commit');
echo "PASS privileges, ownership, picture lifecycle, evidence linking, atomic failure, retry, cleanup and audit fixtures.\n";

$peer = pg_connect("host=127.0.0.1 port={$port} dbname=postgres user=postgres connect_timeout=3", PGSQL_CONNECT_FORCE_NEW);
check($peer !== false, 'Could not start independent review connection.');
sql('begin');
$reserve(45,'correction',4,$broken,$files(1));
stage(45,1,$digest);
sql('commit');
sql('begin');
$new = json_decode($commit(45,$broken), true, 512, JSON_THROW_ON_ERROR);
$reviewId = $new['request_id'];
check(pg_query($peer, 'begin; set local role authenticated') !== false, 'Admin fixture role unavailable.');
check(pg_query_params($peer, "select set_config('request.jwt.claims',$1,true)",
    [json(['sub'=>uuid(3),'session_id'=>uuid(13)])]) !== false, 'Admin fixture identity unavailable.');
$visible = pg_query_params($peer, 'select count(*) from public.profile_correction_requests where id=$1', [$reviewId]);
check(
    $visible !== false && (pg_fetch_row($visible)[0] ?? null) === '0',
    'Incomplete correction visible to Admin.'
);
sql('commit');
$visible = pg_query_params($peer, 'select jsonb_array_length(supporting_documents) from public.profile_correction_requests where id=$1', [$reviewId]);
check(
    $visible !== false && (pg_fetch_row($visible)[0] ?? null) === '1',
    'Committed evidence not visible to Admin.'
);
$decision = pg_query_params($peer, "select public.review_doctor_profile_correction($1,true,'Fixture')", [$reviewId]);
check(
    $decision !== false && (pg_fetch_row($decision)[0] ?? null) === 'approved',
    'Admin review failed.'
);
$toReject = scalar("select id::text from public.profile_correction_requests where doctor_id=$1 and field_name='full_name'", [uuid(21)]);
$decision = pg_query_params($peer, "select public.review_doctor_profile_correction($1,false,'Fixture')", [$toReject]);
check($decision !== false && (pg_fetch_row($decision)[0] ?? null) === 'rejected', 'Admin rejection failed.');
pg_query($peer, 'commit');
check(scalar('select full_name from public.doctor_profiles where id=$1', [uuid(21)]) === 'Fixture Doctor',
    'Rejected correction changed the saved profile.');
check(scalar("select count(*) from public.audit_logs where action in ('correction_approved','correction_rejected')") === '2',
    'Correction decision audit events missing.');
sql('begin');
sql("select set_config('request.jwt.claims',$1,true)", [json(['sub'=>uuid(1),'session_id'=>uuid(11)])]);
sql('set local role authenticated');
$notification = scalar("select id::text from public.notifications where reference_id=$1 and type='profile_correction'", [$reviewId]);
check($notification !== null && scalar("select count(*) from public.notifications where type='profile_correction' and not is_read") === '2',
    'Correction outcome notifications missing.');
scalar('select public.mark_doctor_module_notification_read($1)', [$notification]);
check(scalar('select is_read from public.notifications where id=$1', [$notification]) === 't', 'Read status was not persisted.');
sql('commit');
echo "PASS independent Administrator review, atomic evidence visibility, rejection, outcome notices, read status and audit.\n";

if (getenv('DOCTOR_MEDIA_TEST_STORAGE_ORIGIN')) {
    require_once $root . '/app/services/doctor-media-worker.php';
    $connection = new PDO("pgsql:host=127.0.0.1;port={$port};dbname=postgres", 'postgres');
    $connection->exec('set role doctor_media_worker');
    $storage = new DoctorMediaStorage(getenv('DOCTOR_MEDIA_TEST_STORAGE_ORIGIN'), 'sb_secret_disposable_fixture');
    $worker = new DoctorMediaWorker($connection, SupabaseClient::fromEnvironment(), $storage, new DoctorMediaValidation(null, null));
    $token = 'e30.' . rtrim(strtr(base64_encode(json([
        'sub' => uuid(1), 'session_id' => uuid(11), 'role' => 'authenticated', 'exp' => time() + 600,
    ])), '+/', '-_'), '=') . '.fixture';
    $pictureFile = tempnam(sys_get_temp_dir(), 'doctor-media-picture-');
    if ($pictureFile === false) {
        throw new RuntimeException('Unable to create picture fixture.');
    }
    try {
        imagepng(imagecreatetruecolor(12, 12), $pictureFile);
        if (getenv('DOCTOR_MEDIA_TEST_GATEWAY') === '1') {
            require_once $root . '/app/services/doctor-media-gateway.php';
            sql("create role doctor_media_fixture_login login noinherit; grant doctor_media_worker to doctor_media_fixture_login");
            $fixture = [['path' => $pictureFile, 'name' => 'gateway.png']];
            $operation = DoctorMediaGateway::operationId();
            $upload = ['kind' => 'picture', 'operation' => $operation, 'version' => 5];
            $outcome = DoctorMediaGateway::send($token, $upload, $fixture);
            check($outcome['state'] === 'committed', 'Gateway upload was not committed.');
            $originalKey = scalar('select profile_picture_path from public.doctor_profiles where id=$1', [uuid(21)]);
            check(DoctorMediaGateway::send($token, $upload, $fixture) === $outcome, 'Gateway replay changed the result.');
            check(DoctorMediaGateway::send($token, ['kind' => 'result', 'operation' => $operation]) === $outcome, 'Gateway reconciliation failed.');
            $replacement = DoctorMediaGateway::send($token, [
                'kind' => 'picture', 'operation' => DoctorMediaGateway::operationId(), 'version' => 6,
            ], $fixture);
            check($replacement['state'] === 'committed', 'Gateway replacement was not committed.');
            $replacementKey = scalar('select profile_picture_path from public.doctor_profiles where id=$1', [uuid(21)]);
            check($originalKey !== null && $replacementKey !== null && $originalKey !== $replacementKey, 'Picture key was reused.');
            $removed = DoctorMediaGateway::send($token, [
                'kind' => 'remove_picture', 'operation' => DoctorMediaGateway::operationId(), 'version' => 7,
            ]);
            check($removed['state'] === 'committed', 'Gateway removal was not committed.');
            $worker->cleanup();
            check(scalar('select count(*) from storage.objects where name in ($1,$2)', [$originalKey,$replacementKey]) === '0',
                'Retired pictures were not removed through Storage cleanup.');
            $before = scalar('select count(*) from public.profile_correction_requests');
            try {
                DoctorMediaGateway::send($token, [
                    'kind' => 'correction', 'operation' => DoctorMediaGateway::operationId(), 'version' => 8,
                    'correction' => ['field' => 'full_name', 'proposed' => 'Fixture', 'reason' => 'Fixture'],
                ], $fixture);
                throw new RuntimeException('Retired evidence ingress accepted a correction.');
            } catch (SupabaseException $error) {
                check($error->getCode() === 410, 'Retired evidence ingress must return Gone.');
            }
            check(scalar('select count(*) from public.profile_correction_requests') === $before, 'Rejected evidence created a request.');
            echo "PASS multipart web-to-worker transport, upload, replacement, removal, replay and retired evidence rejection.\n";
            $webOrigin = getenv('DOCTOR_MEDIA_TEST_WEB_ORIGIN');
            if ($webOrigin && preg_match('~\Ahttp://127\.0\.0\.1:[0-9]+\z~', $webOrigin)) {
                $http = curl_init();
                curl_setopt_array($http, [CURLOPT_RETURNTRANSFER => true, CURLOPT_COOKIEFILE => '', CURLOPT_TIMEOUT => 10,
                    CURLOPT_FOLLOWLOCATION => false]);
                $get = static function (string $path) use ($http, $webOrigin): string {
                    curl_setopt_array($http, [CURLOPT_URL => $webOrigin . $path, CURLOPT_HTTPGET => true]);
                    return curl_exec($http);
                };
                $csrf = $get('/fixture-login');
                $page = $get('/doctor/profile.php');
                check(preg_match('/name="picture_ticket" value="([^"]+)"/', $page, $ticket) === 1, 'Picture controls not present in actual Profile route.');
                $submit = static function (string $csrfToken) use ($http, $webOrigin, $ticket, $pictureFile): int {
                    curl_setopt_array($http, [CURLOPT_URL => $webOrigin . '/doctor/profile-picture.php',
                        CURLOPT_POST => true, CURLOPT_POSTFIELDS => [
                            'csrf' => $csrfToken, 'picture_action' => 'picture', 'picture_ticket' => $ticket[1],
                            'media[0]' => new CURLFile($pictureFile, 'image/png', 'fixture.png'),
                        ]]);
                    curl_exec($http);
                    return curl_getinfo($http, CURLINFO_RESPONSE_CODE);
                };
                check($submit('bad-csrf') === 403, 'Picture request bypassed CSRF.');
                check($submit($csrf) === 303, 'Picture route did not redirect after save.');
                check(str_contains($get('/doctor/profile.php'), 'Profile picture saved.'), 'Picture save notice missing.');
                check(scalar('select version from public.doctor_profiles where id=$1', [uuid(21)]) === '9', 'Picture handler did not commit a versioned write.');
                $savedImage = $get('/doctor/profile-media.php?kind=picture');
                check(curl_getinfo($http, CURLINFO_RESPONSE_CODE) === 200
                    && str_starts_with($savedImage, "\x89PNG"), 'Saved private picture did not display.');
                $roundTrips = [];
                for ($sample = 0; $sample < 20; $sample++) {
                    $get('/doctor/profile.php');
                    $roundTrips[] = curl_getinfo($http, CURLINFO_TOTAL_TIME);
                }
                sort($roundTrips);
                printf("MEASURE local synthetic Profile GET, n=20, median=%.3fs, p95=%.3fs.\n",
                    ($roundTrips[9] + $roundTrips[10]) / 2, $roundTrips[18]);
                check(preg_match('/name="picture_action" value="remove_picture">\s*<input[^>]+name="picture_ticket" value="([^"]+)"/',
                    $get('/doctor/profile.php'), $removeTicket) === 1, 'Removal control missing.');
                curl_setopt_array($http, [CURLOPT_URL => $webOrigin . '/doctor/profile-picture.php',
                    CURLOPT_POST => true, CURLOPT_POSTFIELDS => [
                        'csrf' => $csrf, 'picture_action' => 'remove_picture',
                        'picture_ticket' => $removeTicket[1], 'confirm_remove' => '1',
                    ]]);
                curl_exec($http);
                check(curl_getinfo($http, CURLINFO_RESPONSE_CODE) === 303
                    && scalar('select profile_picture_path from public.doctor_profiles where id=$1', [uuid(21)]) === null,
                    'Picture removal did not clear the reference.');
                check(str_contains($get('/doctor/profile.php'), 'Profile picture removed.'), 'Picture removal notice missing.');
                curl_close($http);
                echo "PASS authenticated actual Profile HTTP form, invalid CSRF rejection, multipart picture save and feedback.\n";
            }
        } else {
        $created = $worker->execute($token, uuid(51), 'picture', 5, [['path' => $pictureFile, 'name' => 'photo.png']]);
        $key = scalar('select profile_picture_path from public.doctor_profiles where id=$1', [uuid(21)]);
        check($created['state'] === 'committed' && $key !== null && $worker->result($token, uuid(51)) === $created,
            'Worker did not verify the lost upload response and commit.');
        $replacementResult = $worker->execute($token, uuid(52), 'picture', 6, [['path' => $pictureFile, 'name' => 'replacement.png']]);
        $nextKey = scalar('select profile_picture_path from public.doctor_profiles where id=$1', [uuid(21)]);
        check($replacementResult['state'] === 'committed' && $nextKey !== null && $nextKey !== $key,
            'Worker did not replace the picture.');
        $removed = $worker->execute($token, uuid(53), 'remove_picture', 7, []);
        check($removed['state'] === 'committed' && scalar('select profile_picture_path from public.doctor_profiles where id=$1', [uuid(21)]) === null,
            'Worker did not remove picture reference.');
        $worker->cleanup();
        check(scalar("select count(*) from storage.objects where name in ($1,$2)", [$key,$nextKey]) === '0',
            'Worker did not call Storage cleanup.');
        echo "PASS PHP worker, PostgreSQL bridge, loopback Auth/Storage upload, lost response, replacement, removal and API cleanup.\n";
        }
    } finally {
        unlink($pictureFile);
    }
}

sql('begin');
sql("select set_config('request.jwt.claims',$1,true)", [json(['sub'=>uuid(1),'session_id'=>uuid(11)])]);
sql('set local role authenticated');
$savedVersion = scalar('select version from public.doctor_profiles where id=$1', [uuid(21)]);
check($savedVersion !== null, 'Own profile read regression.');
scalar("select public.update_doctor_profile($1,'{\"contact_number\":\"555\"}')", [$savedVersion]);
check(scalar('select contact_number from public.doctor_profiles where id=$1', [uuid(21)]) === '555', 'Editable profile regression.');
sql('rollback');
echo "PASS existing authenticated profile read and versioned update database regression.\n";

sql(file_get_contents($root . '/supabase/rollback/doctor-media-disable.sql'));
check(scalar("select not has_schema_privilege('doctor_media_worker','doctor_media_private','usage')
 and not has_function_privilege('doctor_media_worker','doctor_media_private.next_cleanup()','execute')
 and pg_get_functiondef('doctor_internal.verified_object(text,text,uuid,text,bigint)'::regprocedure) not like '%doctor_media_private%'") === 't',
    'Rollback did not restore the previous access boundary.');
check(scalar('select count(*) from public.profile_correction_requests where id=$1', [$reviewId]) === '1',
    'Rollback removed a committed request.');
echo "PASS non-destructive rollback and effective grant removal.\n";
