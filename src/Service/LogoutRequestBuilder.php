<?php

namespace Drupal\drupal_saml_bridge\Service;

use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Routing\UrlGeneratorInterface;

/**
 * Service for building SAML LogoutRequests.
 */
class LogoutRequestBuilder {

  /**
   * The config factory.
   *
   * @var \Drupal\Core\Config\ConfigFactoryInterface
   */
  protected $configFactory;

  /**
   * The certificate manager.
   *
   * @var \Drupal\drupal_saml_bridge\Service\CertificateManager
   */
  protected $certificateManager;

  /**
   * The URL generator.
   *
   * @var \Drupal\Core\Routing\UrlGeneratorInterface
   */
  protected $urlGenerator;

  /**
   * Constructs a LogoutRequestBuilder object.
   *
   * @param \Drupal\Core\Config\ConfigFactoryInterface $config_factory
   *   The config factory.
   * @param \Drupal\drupal_saml_bridge\Service\CertificateManager $certificate_manager
   *   The certificate manager.
   * @param \Drupal\Core\Routing\UrlGeneratorInterface $url_generator
   *   The URL generator.
   */
  public function __construct(
    ConfigFactoryInterface $config_factory,
    CertificateManager $certificate_manager,
    UrlGeneratorInterface $url_generator
  ) {
    $this->configFactory = $config_factory;
    $this->certificateManager = $certificate_manager;
    $this->urlGenerator = $url_generator;
  }

  /**
   * Build a LogoutRequest.
   *
   * @param string $name_id
   *   The NameID to logout.
   * @param string $session_index
   *   The session index.
   * @param string $idp_id
   *   The Identity Provider ID.
   *
   * @return string
   *   Base64 encoded LogoutRequest.
   */
  public function build(string $name_id, string $session_index, string $idp_id): string {
    $request_id = '_' . bin2hex(random_bytes(16));
    $issue_instant = gmdate('Y-m-d\TH:i:s\Z');

    $idp_config = $this->configFactory->get("drupal_saml_bridge.idp.{$idp_id}");
    $sp_config = $this->configFactory->get('drupal_saml_bridge.settings');

    $entity_id = $sp_config->get('sp_entity_id') ?? \Drupal::request()->getSchemeAndHttpHost();
    $slo_url = $idp_config->get('slo_url');

    $xml = <<<XML
<?xml version="1.0" encoding="UTF-8"?>
<samlp:LogoutRequest
    xmlns:samlp="urn:oasis:names:tc:SAML:2.0:protocol"
    xmlns:saml="urn:oasis:names:tc:SAML:2.0:assertion"
    ID="{$request_id}"
    Version="2.0"
    IssueInstant="{$issue_instant}"
    Destination="{$slo_url}">
    <saml:Issuer>{$entity_id}</saml:Issuer>
    <saml:NameID Format="urn:oasis:names:tc:SAML:1.1:nameid-format:emailAddress">{$name_id}</saml:NameID>
    <samlp:SessionIndex>{$session_index}</samlp:SessionIndex>
</samlp:LogoutRequest>
XML;

    return base64_encode($xml);
  }

}
