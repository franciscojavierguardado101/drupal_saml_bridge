<?php

namespace Drupal\drupal_saml_bridge\Service;

use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;

/**
 * Service for managing Identity Providers.
 */
class IdpManager {

  /**
   * The config factory.
   *
   * @var \Drupal\Core\Config\ConfigFactoryInterface
   */
  protected $configFactory;

  /**
   * The entity type manager.
   *
   * @var \Drupal\Core\Entity\EntityTypeManagerInterface
   */
  protected $entityTypeManager;

  /**
   * Constructs an IdpManager object.
   *
   * @param \Drupal\Core\Config\ConfigFactoryInterface $config_factory
   *   The config factory.
   * @param \Drupal\Core\Entity\EntityTypeManagerInterface $entity_type_manager
   *   The entity type manager.
   */
  public function __construct(
    ConfigFactoryInterface $config_factory,
    EntityTypeManagerInterface $entity_type_manager
  ) {
    $this->configFactory = $config_factory;
    $this->entityTypeManager = $entity_type_manager;
  }

  /**
   * Get all configured Identity Providers.
   *
   * @return array
   *   Array of IdP configurations keyed by IdP ID.
   */
  public function getAllIdps(): array {
    $idps = [];
    $config_names = $this->configFactory->listAll('drupal_saml_bridge.idp.');

    foreach ($config_names as $config_name) {
      $idp_id = substr($config_name, strlen('drupal_saml_bridge.idp.'));
      $config = $this->configFactory->get($config_name);

      $idps[$idp_id] = [
        'id' => $idp_id,
        'label' => $config->get('label'),
        'enabled' => $config->get('enabled'),
        'entity_id' => $config->get('entity_id'),
        'sso_url' => $config->get('sso_url'),
        'slo_url' => $config->get('slo_url'),
      ];
    }

    return $idps;
  }

  /**
   * Get enabled Identity Providers.
   *
   * @return array
   *   Array of enabled IdP configurations.
   */
  public function getEnabledIdps(): array {
    return array_filter($this->getAllIdps(), function ($idp) {
      return !empty($idp['enabled']);
    });
  }

  /**
   * Get an Identity Provider configuration.
   *
   * @param string $idp_id
   *   The IdP ID.
   *
   * @return array|null
   *   The IdP configuration or NULL if not found.
   */
  public function getIdp(string $idp_id): ?array {
    $config = $this->configFactory->get("drupal_saml_bridge.idp.{$idp_id}");

    if ($config->isNew()) {
      return NULL;
    }

    return [
      'id' => $idp_id,
      'label' => $config->get('label'),
      'enabled' => $config->get('enabled'),
      'entity_id' => $config->get('entity_id'),
      'sso_url' => $config->get('sso_url'),
      'slo_url' => $config->get('slo_url'),
      'certificate' => $config->get('certificate'),
      'attribute_mapping' => $config->get('attribute_mapping'),
    ];
  }

  /**
   * Check if an IdP exists and is enabled.
   *
   * @param string $idp_id
   *   The IdP ID.
   *
   * @return bool
   *   TRUE if enabled, FALSE otherwise.
   */
  public function isIdpEnabled(string $idp_id): bool {
    $idp = $this->getIdp($idp_id);
    return $idp && !empty($idp['enabled']);
  }

}
