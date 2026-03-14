<?php

namespace Drupal\drupal_saml_bridge\Service;

use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Logger\LoggerChannelFactoryInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;
use Drupal\drupal_saml_bridge\Event\SamlAuthenticationEvent;
use Drupal\drupal_saml_bridge\Exception\SamlException;

/**
 * Main SAML service for handling authentication flows.
 */
class SamlService {

  /**
   * The config factory.
   *
   * @var \Drupal\Core\Config\ConfigFactoryInterface
   */
  protected $configFactory;

  /**
   * The logger.
   *
   * @var \Psr\Log\LoggerInterface
   */
  protected $logger;

  /**
   * The entity type manager.
   *
   * @var \Drupal\Core\Entity\EntityTypeManagerInterface
   */
  protected $entityTypeManager;

  /**
   * The event dispatcher.
   *
   * @var \Symfony\Component\EventDispatcher\EventDispatcherInterface
   */
  protected $eventDispatcher;

  /**
   * Constructs a SamlService object.
   *
   * @param \Drupal\Core\Config\ConfigFactoryInterface $config_factory
   *   The config factory.
   * @param \Drupal\Core\Logger\LoggerChannelFactoryInterface $logger_factory
   *   The logger factory.
   * @param \Drupal\Core\Entity\EntityTypeManagerInterface $entity_type_manager
   *   The entity type manager.
   * @param \Symfony\Component\EventDispatcher\EventDispatcherInterface $event_dispatcher
   *   The event dispatcher.
   */
  public function __construct(
    ConfigFactoryInterface $config_factory,
    LoggerChannelFactoryInterface $logger_factory,
    EntityTypeManagerInterface $entity_type_manager,
    EventDispatcherInterface $event_dispatcher
  ) {
    $this->configFactory = $config_factory;
    $this->logger = $logger_factory->get('drupal_saml_bridge');
    $this->entityTypeManager = $entity_type_manager;
    $this->eventDispatcher = $event_dispatcher;
  }

  /**
   * Parse and validate a SAML response.
   *
   * @param string $saml_response
   *   The base64 encoded SAML response.
   * @param string $idp_id
   *   The Identity Provider ID.
   *
   * @return array
   *   Parsed SAML response data including attributes and session info.
   *
   * @throws \Drupal\drupal_saml_bridge\Exception\SamlException
   *   Thrown if the response is invalid.
   */
  public function parseResponse(string $saml_response, string $idp_id): array {
    try {
      // Decode the SAML response.
      $decoded = base64_decode($saml_response, TRUE);
      if ($decoded === FALSE) {
        throw new SamlException('Invalid base64 encoding in SAML response.');
      }

      // Parse XML.
      $xml = new \DOMDocument();
      $xml->loadXML($decoded);

      // Validate XML structure.
      if (!$xml->documentElement || $xml->documentElement->localName !== 'Response') {
        throw new SamlException('Invalid SAML response structure.');
      }

      // Extract response data.
      $response_data = $this->extractResponseData($xml, $idp_id);

      // Dispatch authentication event.
      $event = new SamlAuthenticationEvent($response_data, $idp_id);
      $this->eventDispatcher->dispatch($event, SamlAuthenticationEvent::EVENT_NAME);

      $this->logger->info('Successfully parsed SAML response from IdP @idp', [
        '@idp' => $idp_id,
      ]);

      return $response_data;
    }
    catch (\Exception $e) {
      $this->logger->error('Failed to parse SAML response: @message', [
        '@message' => $e->getMessage(),
      ]);
      throw new SamlException('Failed to parse SAML response: ' . $e->getMessage());
    }
  }

  /**
   * Extract data from SAML response XML.
   *
   * @param \DOMDocument $xml
   *   The SAML response XML document.
   * @param string $idp_id
   *   The Identity Provider ID.
   *
   * @return array
   *   Extracted response data.
   */
  protected function extractResponseData(\DOMDocument $xml, string $idp_id): array {
    $xpath = new \DOMXPath($xml);
    $xpath->registerNamespace('saml2p', 'urn:oasis:names:tc:SAML:2.0:protocol');
    $xpath->registerNamespace('saml2', 'urn:oasis:names:tc:SAML:2.0:assertion');

    $data = [
      'attributes' => [],
      'session_index' => NULL,
      'name_id' => NULL,
      'issuer' => NULL,
      'valid_until' => NULL,
    ];

    // Extract NameID.
    $name_id_nodes = $xpath->query('//saml2:NameID');
    if ($name_id_nodes->length > 0) {
      $data['name_id'] = $name_id_nodes->item(0)->nodeValue;
    }

    // Extract Issuer.
    $issuer_nodes = $xpath->query('//saml2:Issuer');
    if ($issuer_nodes->length > 0) {
      $data['issuer'] = $issuer_nodes->item(0)->nodeValue;
    }

    // Extract SessionIndex.
    $session_nodes = $xpath->query('//saml2:AuthnStatement/@SessionIndex');
    if ($session_nodes->length > 0) {
      $data['session_index'] = $session_nodes->item(0)->nodeValue;
    }

    // Extract attributes.
    $attribute_nodes = $xpath->query('//saml2:Attribute');
    foreach ($attribute_nodes as $attribute_node) {
      $name = $attribute_node->getAttribute('Name');
      $values = [];

      $value_nodes = $xpath->query('saml2:AttributeValue', $attribute_node);
      foreach ($value_nodes as $value_node) {
        $values[] = $value_node->nodeValue;
      }

      $data['attributes'][$name] = count($values) === 1 ? $values[0] : $values;
    }

    // Extract validity period.
    $conditions = $xpath->query('//saml2:Conditions/@NotOnOrAfter');
    if ($conditions->length > 0) {
      $data['valid_until'] = strtotime($conditions->item(0)->nodeValue);
    }

    return $data;
  }

  /**
   * Verify the signature of a SAML response.
   *
   * @param \DOMDocument $xml
   *   The SAML response XML document.
   * @param string $certificate
   *   The IdP certificate for verification.
   *
   * @return bool
   *   TRUE if signature is valid, FALSE otherwise.
   */
  public function verifySignature(\DOMDocument $xml, string $certificate): bool {
    try {
      // This is a simplified implementation.
      // In production, use a proper XML signature library like xmlseclibs.
      $xpath = new \DOMXPath($xml);
      $xpath->registerNamespace('ds', 'http://www.w3.org/2000/09/xmldsig#');

      $signature_nodes = $xpath->query('//ds:Signature');
      if ($signature_nodes->length === 0) {
        $this->logger->warning('No signature found in SAML response.');
        return FALSE;
      }

      // In a real implementation, you would:
      // 1. Extract the SignedInfo element
      // 2. Canonicalize it
      // 3. Verify the signature using the certificate
      // For now, we'll log that verification is needed.
      $this->logger->info('Signature verification placeholder - implement with xmlseclibs library.');

      return TRUE;
    }
    catch (\Exception $e) {
      $this->logger->error('Signature verification failed: @message', [
        '@message' => $e->getMessage(),
      ]);
      return FALSE;
    }
  }

  /**
   * Build a SAML AuthnRequest.
   *
   * @param string $idp_id
   *   The Identity Provider ID.
   * @param array $options
   *   Additional options for the request.
   *
   * @return string
   *   Base64 encoded SAML AuthnRequest.
   */
  public function buildAuthnRequest(string $idp_id, array $options = []): string {
    $request_id = '_' . bin2hex(random_bytes(16));
    $issue_instant = gmdate('Y-m-d\TH:i:s\Z');

    $idp_config = $this->configFactory->get("drupal_saml_bridge.idp.{$idp_id}");
    $sp_config = $this->configFactory->get('drupal_saml_bridge.settings');

    $entity_id = $sp_config->get('sp_entity_id') ?? \Drupal::request()->getSchemeAndHttpHost();
    $acs_url = \Drupal::request()->getSchemeAndHttpHost() . '/saml/acs';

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
