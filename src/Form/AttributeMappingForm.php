<?php

namespace Drupal\drupal_saml_bridge\Form;

use Drupal\Core\Form\ConfigFormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\drupal_saml_bridge\Service\AttributeMapper;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Configure attribute mapping for SAML.
 */
class AttributeMappingForm extends ConfigFormBase {

  /**
   * The attribute mapper service.
   *
   * @var \Drupal\drupal_saml_bridge\Service\AttributeMapper
   */
  protected $attributeMapper;

  /**
   * Constructs an AttributeMappingForm object.
   *
   * @param \Drupal\drupal_saml_bridge\Service\AttributeMapper $attribute_mapper
   *   The attribute mapper service.
   */
  public function __construct(AttributeMapper $attribute_mapper) {
    $this->attributeMapper = $attribute_mapper;
  }

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container) {
    return new static(
      $container->get('drupal_saml_bridge.attribute_mapper')
    );
  }

  /**
   * {@inheritdoc}
   */
  protected function getEditableConfigNames() {
    return ['drupal_saml_bridge.attribute_mapping'];
  }

  /**
   * {@inheritdoc}
   */
  public function getFormId() {
    return 'drupal_saml_bridge_attribute_mapping';
  }

  /**
   * {@inheritdoc}
   */
  public function buildForm(array $form, FormStateInterface $form_state) {
    $config = $this->config('drupal_saml_bridge.attribute_mapping');

    $form['description'] = [
      '#markup' => '<p>' . $this->t('Map SAML attributes to Drupal user fields. These mappings apply to all Identity Providers.') . '</p>',
    ];

    $form['mappings'] = [
      '#type' => 'table',
      '#header' => [
        $this->t('SAML Attribute'),
        $this->t('Drupal Field'),
        $this->t('Operations'),
      ],
      '#empty' => $this->t('No attribute mappings configured.'),
    ];

    $mappings = $config->get('mappings') ?? [];
    $available_fields = $this->attributeMapper->getAvailableUserFields();

    foreach ($mappings as $key => $mapping) {
      $form['mappings'][$key]['saml_attribute'] = [
        '#type' => 'textfield',
        '#default_value' => $mapping['saml_attribute'] ?? '',
        '#size' => 30,
      ];

      $form['mappings'][$key]['drupal_field'] = [
        '#type' => 'select',
        '#options' => $available_fields,
        '#default_value' => $mapping['drupal_field'] ?? '',
      ];

      $form['mappings'][$key]['remove'] = [
        '#type' => 'submit',
        '#value' => $this->t('Remove'),
        '#name' => 'remove_' . $key,
        '#submit' => ['::removeMapping'],
        '#ajax' => [
          'callback' => '::ajaxCallback',
          'wrapper' => 'attribute-mappings-wrapper',
        ],
      ];
    }

    // Add new mapping row.
    $form['new_mapping'] = [
      '#type' => 'details',
      '#title' => $this->t('Add New Mapping'),
      '#open' => TRUE,
    ];

    $form['new_mapping']['new_saml_attribute'] = [
      '#type' => 'textfield',
      '#title' => $this->t('SAML Attribute'),
      '#description' => $this->t('The name of the SAML attribute (e.g., "department", "employeeNumber").'),
    ];

    $form['new_mapping']['new_drupal_field'] = [
      '#type' => 'select',
      '#title' => $this->t('Drupal Field'),
      '#options' => ['' => $this->t('- Select -')] + $available_fields,
      '#description' => $this->t('The Drupal user field to map to.'),
    ];

    $form['new_mapping']['add_mapping'] = [
      '#type' => 'submit',
      '#value' => $this->t('Add Mapping'),
      '#submit' => ['::addMapping'],
    ];

    return parent::buildForm($form, $form_state);
  }

  /**
   * Submit handler to add a new mapping.
   */
  public function addMapping(array &$form, FormStateInterface $form_state) {
    $saml_attr = $form_state->getValue('new_saml_attribute');
    $drupal_field = $form_state->getValue('new_drupal_field');

    if (empty($saml_attr) || empty($drupal_field)) {
      $this->messenger()->addWarning($this->t('Please fill in both fields.'));
      return;
    }

    $config = $this->configFactory()->getEditable('drupal_saml_bridge.attribute_mapping');
    $mappings = $config->get('mappings') ?? [];

    $mappings[] = [
      'saml_attribute' => $saml_attr,
      'drupal_field' => $drupal_field,
    ];

    $config->set('mappings', $mappings)->save();

    $this->messenger()->addStatus($this->t('Attribute mapping added.'));
    $form_state->setRebuild();
  }

  /**
   * Submit handler to remove a mapping.
   */
  public function removeMapping(array &$form, FormStateInterface $form_state) {
    $trigger = $form_state->getTriggeringElement();
    $key = str_replace('remove_', '', $trigger['#name']);

    $config = $this->configFactory()->getEditable('drupal_saml_bridge.attribute_mapping');
    $mappings = $config->get('mappings') ?? [];

    if (isset($mappings[$key])) {
      unset($mappings[$key]);
      $mappings = array_values($mappings); // Re-index.
      $config->set('mappings', $mappings)->save();

      $this->messenger()->addStatus($this->t('Attribute mapping removed.'));
    }

    $form_state->setRebuild();
  }

  /**
   * {@inheritdoc}
   */
  public function submitForm(array &$form, FormStateInterface $form_state) {
    $mappings = [];

    foreach ($form_state->getValue('mappings', []) as $mapping) {
      if (!empty($mapping['saml_attribute']) && !empty($mapping['drupal_field'])) {
        $mappings[] = [
          'saml_attribute' => $mapping['saml_attribute'],
          'drupal_field' => $mapping['drupal_field'],
        ];
      }
    }

    $this->config('drupal_saml_bridge.attribute_mapping')
      ->set('mappings', $mappings)
      ->save();

    parent::submitForm($form, $form_state);
  }

}
