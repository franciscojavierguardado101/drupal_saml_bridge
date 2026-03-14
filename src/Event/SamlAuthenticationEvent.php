<?php

namespace Drupal\drupal_saml_bridge\Event;

use Symfony\Contracts\EventDispatcher\Event;

/**
 * Event dispatched when SAML authentication occurs.
 */
class SamlAuthenticationEvent extends Event {

  const EVENT_NAME = 'drupal_saml_bridge.authentication';

  /**
   * The SAML response data.
   *
   * @var array
   */
  protected $responseData;

  /**
   * The Identity Provider ID.
   *
   * @var string
   */
  protected $idpId;

  /**
   * Constructs a SamlAuthenticationEvent object.
   *
   * @param array $response_data
   *   The SAML response data.
   * @param string $idp_id
   *   The Identity Provider ID.
   */
  public function __construct(array $response_data, string $idp_id) {
    $this->responseData = $response_data;
    $this->idpId = $idp_id;
  }

  /**
   * Get the response data.
   *
   * @return array
   *   The response data.
   */
  public function getResponseData(): array {
    return $this->responseData;
  }

  /**
   * Get the IdP ID.
   *
   * @return string
   *   The IdP ID.
   */
  public function getIdpId(): string {
    return $this->idpId;
  }

  /**
   * Get SAML attributes.
   *
   * @return array
   *   The SAML attributes.
   */
  public function getAttributes(): array {
    return $this->responseData['attributes'] ?? [];
  }

  /**
   * Get the NameID.
   *
   * @return string|null
   *   The NameID or NULL.
   */
  public function getNameId(): ?string {
    return $this->responseData['name_id'] ?? NULL;
  }

}
