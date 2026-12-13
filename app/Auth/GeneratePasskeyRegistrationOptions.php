<?php

namespace App\Auth;

use Laravel\Passkeys\Actions\GenerateRegistrationOptions;
use Laravel\Passkeys\Passkeys;
use Webauthn\PublicKeyCredentialRpEntity;

/**
 * Same as the package's registration options, but with the app's name as the relying party
 * name: that is what the browser, the OS passkey prompt and password managers show
 * ("Pixelforge Studio" instead of a bare host name). The relying party ID stays the domain.
 */
class GeneratePasskeyRegistrationOptions extends GenerateRegistrationOptions
{
    protected function relyingParty(): PublicKeyCredentialRpEntity
    {
        return PublicKeyCredentialRpEntity::create(
            name: (string) config('app.name'),
            id: Passkeys::relyingPartyId(),
        );
    }
}
