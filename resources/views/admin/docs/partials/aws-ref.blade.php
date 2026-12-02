{{--
    Egységes "AWS-beállítás" hivatkozás a többi admin doksi oldalra: az AWS
    központi oldalának (aws.blade.php) szolgáltatás-szekcióira mutat.
    Használat: @include('admin.docs.partials.aws-ref', ['services' => ['s3', 'dynamodb']])
    A kulcsok az alábbi tömbben vannak; a szekciók horgonya "aws-{kulcs}" (kivéve a lent felsorolt, közös szekciókat).

    A docs csak Superadminnak érhető el, ezért a sor másik admin-szerepkörnek
    (pl. BillingAdmin, UserAdmin) nem jelenik meg - az admin oldalak
    összecsukható leíró kártyájában (components/admin-guide.blade.php) ez
    halott link lenne. Bejelentkezés nélküli (teszt) renderelésnél látszik.
--}}
@php
    $awsRefViewer = auth()->user();
    $awsRefVisible = $awsRefViewer === null || \App\Support\AdminNav::userCanAccessGate($awsRefViewer, 'superadmin');

    $awsRefLabels = [
        's3' => 'S3',
        'dynamodb' => 'DynamoDB',
        'ses' => 'SES (e-mail)',
        'sns' => 'SNS (SMS)',
        'sqs' => 'SQS',
        'monitoring' => 'CloudWatch / ECS monitorozás',
        'cost' => 'Cost Explorer',
        'redis' => 'ElastiCache (Redis)',
        'databases' => 'Aurora / RDS',
        'secrets' => 'Secrets Manager',
        'cloudfront' => 'CloudFront',
        'deploy' => 'ECS / ECR (futtatás, deploy)',
        'env' => 'Env-ek a deployolt taskokra (APP_EXTRA_ENV_JSON)',
    ];

    // Azok a szolgáltatások, amiknek nincs önálló szekciójuk az AWS oldalon.
    $awsRefAnchors = [
        'databases' => 'aws-redis',
        'cloudfront' => 'aws-secrets',
        'deploy' => 'aws-secrets',
    ];
@endphp
@if ($awsRefVisible)
<blockquote class="doc-note">
<p><i class="bi bi-cloud"></i> <strong>AWS-beállítás:</strong>
@foreach ($services as $awsRefService)
<a href="{{ route('admin.docs.aws') }}#{{ $awsRefAnchors[$awsRefService] ?? 'aws-'.$awsRefService }}">{{ $awsRefLabels[$awsRefService] }}</a>@if (! $loop->last), @endif
@endforeach
- a hozzáférés, jogosultság és költség leírása az <a href="{{ route('admin.docs.aws') }}">{{ __('admin-docs.pages.aws.title', [], 'hu') }}</a> oldalon.</p>
</blockquote>
@endif
