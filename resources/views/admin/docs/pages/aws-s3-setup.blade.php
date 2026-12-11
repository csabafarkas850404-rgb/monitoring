@include('admin.docs.partials.aws-ref', ['services' => ['s3']])
<p>Cél: <strong>kizárólag az alap <code>s3</code> disk</strong> (<code>AWS_BUCKET</code>) működésbe hozása, hogy fájl-
(kép/dokumentum-) feltöltést tudj tesztelni lokálban. A többi S3-diszk
(<code>s3_assets</code>, <code>s3_avatars</code>, <code>s3_audits</code>, <code>s3_invoices</code>) mind
visszaesik ugyanerre az egy bucketre, ha a saját env-változójuk üres — külön
bucketet csak akkor kell nekik csinálni, ha éles szétválasztást akarsz.</p>
<blockquote class="doc-note">
<p>A profilkép-feltöltés (<code>ProfileController</code> → <code>AvatarService</code>) a <code>Profile::AVATAR_DISK</code>
(<code>s3_avatars</code>, <strong>publikus</strong> visibility) diszkre ír, tehát ez a guide a
profilkép-feltöltéshez is kell (lásd 2. pont, ACL-ek). A jogi
dokumentumok publikálása (<code>s3</code>), a számla PDF archívum (<code>s3_invoices</code>) szintén S3-ra megy.</p>
</blockquote>
<hr>
<h2>1. IAM felhasználó létrehozása (NE a root fiókot használd)</h2>
<p>A root felhasználó csak a fiók kezdeti beállításához kell — az alkalmazás
soha nem a root kulcsaival dolgozzon.</p>
<ol>
<li>AWS Console → <strong>IAM</strong> → <strong>Users</strong> → <strong>Create user</strong></li>
<li>Felhasználónév: pl. <code>booker-dev-s3</code></li>
<li><strong>"Provide user access to the AWS Management Console"</strong> — hagyd
<strong>kikapcsolva</strong> (nem kell console-login, csak programozott hozzáférés).</li>
<li><strong>Next</strong> → permissions egyelőre kihagyható (a policy-t a 3. lépésben adjuk
hozzá pontosan a bucket létrehozása UTÁN, mert a policy-ben a bucket ARN-ra
hivatkozunk).</li>
<li><strong>Create user</strong></li>
</ol>
<hr>
<h2>2. Bucket létrehozása</h2>
<ol>
<li>
<p>AWS Console → <strong>S3</strong> → <strong>Create bucket</strong></p>
</li>
<li>
<p><strong>Bucket name</strong>: globálisan egyedi, pl. <code>monitoring-dev-&lt;sajat-egyedi-jelzes&gt;</code>
(kisbetű, kötőjel, nincs pont/aláhúzás)</p>
</li>
<li>
<p><strong>AWS Region</strong>: válassz egyet, és jegyezd meg — ez lesz az
<code>AWS_DEFAULT_REGION</code> (pl. <code>eu-central-1</code>)</p>
</li>
<li>
<p><strong>Object Ownership</strong>: válaszd az <strong>"ACLs enabled"</strong> opciót, azon belül
<strong>"Bucket owner preferred"</strong>.</p>
<ul>
<li><em>Miért kell</em>: @include('admin.docs.partials.s3-public-acl')</li>
</ul>
</li>
<li>
<p><strong>Block Public Access settings</strong>: mivel vegyesen lesz benne publikus
(avatar/asset/faq) és privát (audit/invoice) tartalom, és az ACL-eken
keresztül szabályozod az egyes objektumok láthatóságát, itt <strong>vedd ki a
pipát</strong> ebből:</p>
<ul>
<li>"Block public access to buckets and objects granted through new access
control lists (ACLs)"</li>
<li>"Block public access to buckets and objects granted through any access
control lists (ACLs)"</li>
</ul>
<p>A másik két checkbox (bucket policy-alapú blokkolás) maradhat bepipálva,
mert nem bucket policy-t használunk, hanem objektum-ACL-t.</p>
</li>
<li>
<p>A többi beállítást (verziózás, encryption) hagyhatod alapértéken teszt
célra.</p>
</li>
<li>
<p><strong>Create bucket</strong></p>
</li>
</ol>
<hr>
<h2>3. IAM policy létrehozása és csatolása a felhasználóhoz</h2>
<ol>
<li>
<p>IAM → <strong>Policies</strong> → <strong>Create policy</strong> → <strong>JSON</strong> tab, illeszd be (cseréld
ki a <code>BUCKET_NEVE</code>-t a ténylegesre):</p>
<pre class="doc-code"><code class="language-json">{
  "Version": "2012-10-17",
  "Statement": [
    {
      "Sid": "BookerS3BucketList",
      "Effect": "Allow",
      "Action": ["s3:ListBucket"],
      "Resource": "arn:aws:s3:::BUCKET_NEVE"
    },
    {
      "Sid": "BookerS3ObjectAccess",
      "Effect": "Allow",
      "Action": [
        "s3:PutObject",
        "s3:GetObject",
        "s3:DeleteObject",
        "s3:PutObjectAcl"
      ],
      "Resource": "arn:aws:s3:::BUCKET_NEVE/*"
    }
  ]
}
</code></pre>
<ul>
<li><code>PutObjectAcl</code> kell a publikus disk-eknek (<code>visibility =&gt; 'public'</code>
feltöltéshez).</li>
</ul>
</li>
<li>
<p>Policy neve: pl. <code>booker-dev-s3-access</code></p>
</li>
<li>
<p><strong>Create policy</strong></p>
</li>
<li>
<p>IAM → <strong>Users</strong> → <code>booker-dev-s3</code> → <strong>Permissions</strong> tab → <strong>Add
permissions</strong> → <strong>Attach policies directly</strong> → keresd meg és pipáld be a
<code>booker-dev-s3-access</code> policy-t → <strong>Add permissions</strong></p>
</li>
</ol>
<hr>
<h2>4. Access key generálása</h2>
<ol>
<li>IAM → <strong>Users</strong> → <code>booker-dev-s3</code> → <strong>Security credentials</strong> tab</li>
<li><strong>Access keys</strong> szekció → <strong>Create access key</strong></li>
<li>Use case: <strong>"Application running outside AWS"</strong> (vagy "Local code")</li>
<li>Hozd létre, és <strong>mentsd el azonnal</strong> az <strong>Access key ID</strong>-t és a
<strong>Secret access key</strong>-t (a secret csak egyszer jelenik meg).</li>
</ol>
<hr>
<h2>5. <code>.env</code> kitöltése</h2>
<pre class="doc-code"><code class="language-bash">AWS_ACCESS_KEY_ID=&lt;access key id&gt;
AWS_SECRET_ACCESS_KEY=&lt;secret access key&gt;
AWS_DEFAULT_REGION=&lt;pl. eu-central-1&gt;
AWS_BUCKET=&lt;BUCKET_NEVE&gt;
AWS_USE_PATH_STYLE_ENDPOINT=false
</code></pre>
<p>A <code>AWS_AUDIT_BUCKET</code> / <code>AWS_INVOICES_BUCKET</code> / <code>AWS_EXPORTS_BUCKET</code> (GDPR adatexport, <code>s3_exports</code> disk,
privát, <code>account-exports/</code> prefix) / <code>AWS_ASSETS_BUCKET</code> /
<code>AWS_AVATARS_BUCKET</code> sorokat hagyd üresen — mind az
<code>AWS_BUCKET</code>-re fog esni.</p>
<hr>
<h2>6. Gyors teszt (mielőtt a teljes feature-flow-t próbálnád)</h2>
<pre class="doc-code"><code class="language-bash">php artisan tinker
</code></pre>
<pre class="doc-code"><code class="language-php">Storage::disk('s3')-&gt;put('test/hello.txt', 'Sikeres S3 kapcsolat!');
Storage::disk('s3')-&gt;exists('test/hello.txt'); // true
Storage::disk('s3')-&gt;url('test/hello.txt'); // ellenőrizd böngészőben, ha public a szándék
</code></pre>
<p>Ha ez lefut hiba nélkül, és a fájl megjelenik az S3 konzolban a bucketben,
a kapcsolat és a jogosultságok jók.</p>
<p>Utána tesztelheted a projekt tényleges S3-t használó flow-jait is, pl.:</p>
<ul>
<li>
<p>Jogi dokumentum publikálás → <code>App\Services\LegalDocumentPublisher</code> (<code>s3</code>
disk)</p>
</li>
<li>
<p>Számla PDF archívum → <code>App\Jobs\ArchiveInvoicePdfJob</code> (<code>s3_invoices</code>,
fallback <code>s3</code>)</p>
</li>
<li>
<p>Statikus asset-ek → <code>php artisan assets:sync-s3</code> (csak ha
<code>ASSET_DRIVER=s3</code>, <code>s3_assets</code>, fallback <code>s3</code>)</p>
</li>
<li>
<p>Profilkép-feltöltés → <code>App\Services\AvatarService</code>
(<code>s3_avatars</code>, fallback <code>s3</code>)</p>
</li>
</ul>
<p>Az összes S3-diszk egyben (a publikusaknál HTTP-n át az elérhetőséget is
ellenőrizve) a beépített diagnosztikai paranccsal tesztelhető:</p>
<pre class="doc-code"><code class="language-bash">php artisan storage:test-uploads
</code></pre>

