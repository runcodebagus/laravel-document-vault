# Authorization

The package delegates document access decisions to the consuming application's Laravel Gate/Policy.

The package calls the `download` ability before it reads ciphertext from the configured disk or unwraps the document key.

Example policy:

```php
use App\Models\User;
use DocumentVault\Models\SecureDocument;

final class SecureDocumentPolicy
{
    public function download(User $user, SecureDocument $document): bool
    {
        return $document->tenant_id === $user->tenant_id
            && $user->can('review-sensitive-documents');
    }
}
```

Register the policy using the normal Laravel policy registration mechanism. The package does not assume a user model, role system, tenant package, or permission package.

Authorization order is fixed:

```text
document readable?
  -> policy authorize
      -> read ciphertext
      -> verify checksum
      -> unwrap key
      -> decrypt
```

If authorization fails, no object read and no key resolution should occur.
