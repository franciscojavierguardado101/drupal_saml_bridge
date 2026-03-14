<?php

namespace Drupal\drupal_saml_bridge\Service;

use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\File\FileSystemInterface;
use Drupal\Core\Logger\LoggerChannelFactoryInterface;

/**
 * Service for managing certificates and keys.
 */
class CertificateManager {

  /**
   * The config factory.
   *
   * @var \Drupal\Core\Config\ConfigFactoryInterface
   */
  protected $configFactory;

  /**
   * The file system.
   *
   * @var \Drupal\Core\File\FileSystemInterface
   */
  protected $fileSystem;

  /**
   * The logger.
   *
   * @var \Psr\Log\LoggerInterface
   */
  protected $logger;

  /**
   * Constructs a CertificateManager object.
   *
   * @param \Drupal\Core\Config\ConfigFactoryInterface $config_factory
   *   The config factory.
   * @param \Drupal\Core\File\FileSystemInterface $file_system
   *   The file system.
   * @param \Drupal\Core\Logger\LoggerChannelFactoryInterface $logger_factory
   *   The logger factory.
   */
  public function __construct(
    ConfigFactoryInterface $config_factory,
    FileSystemInterface $file_system,
    LoggerChannelFactoryInterface $logger_factory
  ) {
    $this->configFactory = $config_factory;
    $this->fileSystem = $file_system;
    $this->logger = $logger_factory->get('drupal_saml_bridge');
  }

  /**
   * Get the SP certificate.
   *
   * @return string|null
   *   The certificate or NULL if not configured.
   */
  public function getSpCertificate(): ?string {
    return $this->configFactory->get('drupal_saml_bridge.settings')
      ->get('sp_certificate');
  }

  /**
   * Get the SP private key.
   *
   * @return string|null
   *   The private key or NULL if not configured.
   */
  public function getSpPrivateKey(): ?string {
    return $this->configFactory->get('drupal_saml_bridge.settings')
      ->get('sp_private_key');
  }

  /**
   * Get an IdP certificate.
   *
   * @param string $idp_id
   *   The Identity Provider ID.
   *
   * @return string|null
   *   The certificate or NULL if not configured.
   */
  public function getIdpCertificate(string $idp_id): ?string {
    return $this->configFactory->get("drupal_saml_bridge.idp.{$idp_id}")
      ->get('certificate');
  }

  /**
   * Validate a certificate.
   *
   * @param string $certificate
   *   The certificate to validate.
   *
   * @return bool
   *   TRUE if valid, FALSE otherwise.
   */
  public function validateCertificate(string $certificate): bool {
    $cert_resource = openssl_x509_read($certificate);
    if ($cert_resource === FALSE) {
      return FALSE;
    }

    $cert_info = openssl_x509_parse($cert_resource);
    openssl_x509_free($cert_resource);

    // Check if certificate is expired.
    if (isset($cert_info['validTo_time_t'])) {
      if (time() > $cert_info['validTo_time_t']) {
        $this->logger->warning('Certificate has expired.');
        return FALSE;
      }
    }

    return TRUE;
  }

  /**
   * Extract certificate information.
   *
   * @param string $certificate
   *   The certificate.
   *
   * @return array
   *   Certificate information.
   */
  public function getCertificateInfo(string $certificate): array {
    $cert_resource = openssl_x509_read($certificate);
    if ($cert_resource === FALSE) {
      return [];
    }

    $cert_info = openssl_x509_parse($cert_resource);
    openssl_x509_free($cert_resource);

    return [
      'subject' => $cert_info['subject'] ?? [],
      'issuer' => $cert_info['issuer'] ?? [],
      'valid_from' => $cert_info['validFrom_time_t'] ?? NULL,
      'valid_to' => $cert_info['validTo_time_t'] ?? NULL,
    ];
  }

}
