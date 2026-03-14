<?php

namespace Drupal\drupal_saml_bridge\Service;

use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Routing\UrlGeneratorInterface;

/**
 * Service for building SAML AuthnRequests.
 */
class AuthnRequestBuilder {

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
   * Constructs an AuthnRequestBuilder object.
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
   * Build an AuthnRequest.
   *
   * @param string $idp_id
   *   The Identity Provider ID.
   * @param array $options
   *   Additional options.
   *
   * @return string
   *   Base64 encoded AuthnRequest.
   */
  public function build(string $idp_id, array $options = []): string {
    // Implementation would build proper SAML AuthnRequest XML.
    // For now, this is a simplified version.
    $request_id = '_' . bin2hex(random_bytes(16));
    $issue_instant = gmdate('Y-m-d\TH:i:s\Z');

    $idp_config = $this->configFactory->get("drupal_saml_bridge.idp.{$idp_id}");
    $sp_config = $this->configFactory->get('drupal_saml_bridge.settings');

    $entity_id = $sp_config->get('sp_entity_id') ?? \Drupal::request()->getSchemeAndHttpHost();
    $acs_url = $this->urlGenerator->generateFromRoute('drupal_saml_bridge.acs', [], ['absolute' => TRUE]);

    $xml = <<<XML
<?xml version="1.0" encoding="UTF-8"?>
<samlp:AuthnRequest
    xmlns:samlp="urn:oasis:names:tc:SAML:2.0:protocol"
    xmlns:saml="urn:oasis:names:tc:SAML:2.0:assertion"
    ID="{$request_id}"
    Version="2.0"
    IssueInstant="{$issue_instant}"
    Destination="{$idp_config->get('sso_url')}"
    AssertionConsumerServiceURL="{$acs_url}"
    ProtocolBinding="urn:oasis:names:tc:SAML:2.0:bindings:HTTP-POST">
    <saml:Issuer>{$entity_id}</saml:Issuer>
    <samlp:NameIDPolicy Format="urn:oasis:names:tc:SAML:1.1:nameid-format:emailAddress" AllowCreate="true"/>
</samlp:AuthnRequest>
XML;

    return base64_encode($xml);
  }

}
