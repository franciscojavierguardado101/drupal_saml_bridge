<?php

namespace Drupal\drupal_saml_bridge\Service;

use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Logger\LoggerChannelFactoryInterface;
use Drupal\Component\Datetime\TimeInterface;
use Drupal\drupal_saml_bridge\Exception\SamlException;

/**
 * Service for validating SAML responses.
 */
class ResponseValidator {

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
   * The time service.
   *
   * @var \Drupal\Component\Datetime\TimeInterface
   */
  protected $time;

  /**
   * Cache for processed response IDs to prevent replay attacks.
   *
   * @var array
   */
  protected static $processedIds = [];

  /**
   * Constructs a ResponseValidator object.
   *
   * @param \Drupal\Core\Config\ConfigFactoryInterface $config_factory
   *   The config factory.
   * @param \Drupal\Core\Logger\LoggerChannelFactoryInterface $logger_factory
   *   The logger factory.
   * @param \Drupal\Component\Datetime\TimeInterface $time
   *   The time service.
   */
  public function __construct(
    ConfigFactoryInterface $config_factory,
    LoggerChannelFactoryInterface $logger_factory,
    TimeInterface $time
  ) {
    $this->configFactory = $config_factory;
    $this->logger = $logger_factory->get('drupal_saml_bridge');
    $this->time = $time;
  }

  /**
   * Validate a SAML response.
   *
   * @param \DOMDocument $xml
   *   The SAML response XML.
   * @param string $idp_id
   *   The Identity Provider ID.
   *
   * @return bool
   *   TRUE if validation passes.
   *
   * @throws \Drupal\drupal_saml_bridge\Exception\SamlException
   *   Thrown if validation fails.
   */
  public function validate(\DOMDocument $xml, string $idp_id): bool {
    $this->validateTimestamps($xml);
    $this->validateIssuer($xml, $idp_id);
    $this->validateDestination($xml);
    $this->validateResponseId($xml);
    $this->validateStatus($xml);

    $this->logger->info('SAML response validation passed for IdP @idp', [
      '@idp' => $idp_id,
    ]);

    return TRUE;
  }

  /**
   * Validate timestamps to prevent replay attacks.
   *
   * @param \DOMDocument $xml
   *   The SAML response XML.
   *
   * @throws \Drupal\drupal_saml_bridge\Exception\SamlException
   *   Thrown if timestamp validation fails.
   */
  protected function validateTimestamps(\DOMDocument $xml): void {
    $xpath = new \DOMXPath($xml);
    $xpath->registerNamespace('saml2', 'urn:oasis:names:tc:SAML:2.0:assertion');

    $current_time = $this->time->getRequestTime();
    $tolerance = $this->configFactory->get('drupal_saml_bridge.settings')
      ->get('timestamp_tolerance') ?? 300;

    // Check NotBefore.
    $not_before_nodes = $xpath->query('//saml2:Conditions/@NotBefore');
    if ($not_before_nodes->length > 0) {
      $not_before = strtotime($not_before_nodes->item(0)->nodeValue);
      if ($current_time < ($not_before - $tolerance)) {
        throw new SamlException('SAML response is not yet valid (NotBefore check failed).');
      }
    }

    // Check NotOnOrAfter.
    $not_after_nodes = $xpath->query('//saml2:Conditions/@NotOnOrAfter');
    if ($not_after_nodes->length > 0) {
      $not_after = strtotime($not_after_nodes->item(0)->nodeValue);
      if ($current_time >= ($not_after + $tolerance)) {
        throw new SamlException('SAML response has expired (NotOnOrAfter check failed).');
      }
    }
  }

  /**
   * Validate the issuer matches the configured IdP.
   *
   * @param \DOMDocument $xml
   *   The SAML response XML.
   * @param string $idp_id
   *   The Identity Provider ID.
   *
   * @throws \Drupal\drupal_saml_bridge\Exception\SamlException
   *   Thrown if issuer validation fails.
   */
  protected function validateIssuer(\DOMDocument $xml, string $idp_id): void {
    $xpath = new \DOMXPath($xml);
    $xpath->registerNamespace('saml2', 'urn:oasis:names:tc:SAML:2.0:assertion');

    $issuer_nodes = $xpath->query('//saml2:Issuer');
    if ($issuer_nodes->length === 0) {
      throw new SamlException('No Issuer found in SAML response.');
    }

    $issuer = $issuer_nodes->item(0)->nodeValue;
    $expected_issuer = $this->configFactory->get("drupal_saml_bridge.idp.{$idp_id}")
      ->get('entity_id');

    if ($issuer !== $expected_issuer) {
      throw new SamlException(sprintf(
        'Issuer mismatch. Expected: %s, Got: %s',
        $expected_issuer,
        $issuer
      ));
    }
  }

  /**
   * Validate the destination URL.
   *
   * @param \DOMDocument $xml
   *   The SAML response XML.
   *
   * @throws \Drupal\drupal_saml_bridge\Exception\SamlException
   *   Thrown if destination validation fails.
   */
  protected function validateDestination(\DOMDocument $xml): void {
    $xpath = new \DOMXPath($xml);
    $xpath->registerNamespace('saml2p', 'urn:oasis:names:tc:SAML:2.0:protocol');

    $destination_nodes = $xpath->query('/saml2p:Response/@Destination');
    if ($destination_nodes->length > 0) {
      $destination = $destination_nodes->item(0)->nodeValue;
      $expected_destination = \Drupal::request()->getSchemeAndHttpHost() . '/saml/acs';

      if ($destination !== $expected_destination) {
        throw new SamlException('Destination URL mismatch.');
      }
    }
  }

  /**
   * Validate response ID to prevent replay attacks.
   *
   * @param \DOMDocument $xml
   *   The SAML response XML.
   *
   * @throws \Drupal\drupal_saml_bridge\Exception\SamlException
   *   Thrown if response ID has already been processed.
   */
  protected function validateResponseId(\DOMDocument $xml): void {
    $xpath = new \DOMXPath($xml);
    $xpath->registerNamespace('saml2p', 'urn:oasis:names:tc:SAML:2.0:protocol');

    $id_nodes = $xpath->query('/saml2p:Response/@ID');
    if ($id_nodes->length === 0) {
      throw new SamlException('No Response ID found.');
    }

    $response_id = $id_nodes->item(0)->nodeValue;

    if (in_array($response_id, self::$processedIds, TRUE)) {
      throw new SamlException('Replay attack detected: Response ID has already been processed.');
    }

    // Add to processed IDs cache.
    self::$processedIds[] = $response_id;

    // Limit cache size to prevent memory issues.
    if (count(self::$processedIds) > 1000) {
      array_shift(self::$processedIds);
    }
  }

  /**
   * Validate the status code in the response.
   *
   * @param \DOMDocument $xml
   *   The SAML response XML.
   *
   * @throws \Drupal\drupal_saml_bridge\Exception\SamlException
   *   Thrown if status is not success.
   */
  protected function validateStatus(\DOMDocument $xml): void {
    $xpath = new \DOMXPath($xml);
    $xpath->registerNamespace('saml2p', 'urn:oasis:names:tc:SAML:2.0:protocol');

    $status_nodes = $xpath->query('//saml2p:StatusCode/@Value');
    if ($status_nodes->length === 0) {
      throw new SamlException('No status code found in response.');
    }

    $status = $status_nodes->item(0)->nodeValue;
    if ($status !== 'urn:oasis:names:tc:SAML:2.0:status:Success') {
      // Try to get status message for more context.
      $message_nodes = $xpath->query('//saml2p:StatusMessage');
      $message = $message_nodes->length > 0 ? $message_nodes->item(0)->nodeValue : 'Unknown error';

      throw new SamlException(sprintf(
        'SAML authentication failed. Status: %s, Message: %s',
        $status,
        $message
      ));
    }
  }

}
