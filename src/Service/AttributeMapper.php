<?php

namespace Drupal\drupal_saml_bridge\Service;

use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Logger\LoggerChannelFactoryInterface;

/**
 * Service for mapping SAML attributes to Drupal fields.
 */
class AttributeMapper {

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
   * The logger.
   *
   * @var \Psr\Log\LoggerInterface
   */
  protected $logger;

  /**
   * Constructs an AttributeMapper object.
   *
   * @param \Drupal\Core\Config\ConfigFactoryInterface $config_factory
   *   The config factory.
   * @param \Drupal\Core\Entity\EntityTypeManagerInterface $entity_type_manager
   *   The entity type manager.
   * @param \Drupal\Core\Logger\LoggerChannelFactoryInterface $logger_factory
   *   The logger factory.
   */
  public function __construct(
    ConfigFactoryInterface $config_factory,
    EntityTypeManagerInterface $entity_type_manager,
    LoggerChannelFactoryInterface $logger_factory
  ) {
    $this->configFactory = $config_factory;
    $this->entityTypeManager = $entity_type_manager;
    $this->logger = $logger_factory->get('drupal_saml_bridge');
  }

  /**
   * Get available user fields for mapping.
   *
   * @return array
   *   Array of field names and labels.
   */
  public function getAvailableUserFields(): array {
    $fields = [];

    try {
      $field_definitions = $this->entityTypeManager
        ->getStorage('field_config')
        ->loadByProperties(['entity_type' => 'user']);

      foreach ($field_definitions as $field) {
        $fields[$field->getName()] = $field->getLabel();
      }

      // Add base fields.
      $fields['name'] = t('Username');
      $fields['mail'] = t('Email');
      $fields['status'] = t('Status');
      $fields['timezone'] = t('Timezone');
      $fields['langcode'] = t('Language');

    }
    catch (\Exception $e) {
      $this->logger->error('Failed to load user fields: @message', [
        '@message' => $e->getMessage(),
      ]);
    }

    return $fields;
  }

  /**
   * Transform SAML attribute value for Drupal field.
   *
   * @param mixed $value
   *   The SAML attribute value.
   * @param string $field_type
   *   The Drupal field type.
   *
   * @return mixed
   *   The transformed value.
   */
  public function transformValue($value, string $field_type) {
    // Handle arrays.
    if (is_array($value)) {
      $value = reset($value);
    }

    switch ($field_type) {
      case 'boolean':
        return (bool) $value;

      case 'integer':
        return (int) $value;

      case 'decimal':
      case 'float':
        return (float) $value;

      case 'datetime':
        return strtotime($value);

      default:
        return (string) $value;
    }
  }

}
