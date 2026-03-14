<?php

namespace Drupal\drupal_saml_bridge\Controller;

use Drupal\Core\Controller\ControllerBase;
use Drupal\Core\Url;
use Drupal\Core\Link;

/**
 * Controller for Identity Provider management.
 */
class IdpController extends ControllerBase {

  /**
   * List all configured Identity Providers.
   *
   * @return array
   *   Render array.
   */
  public function listIdps() {
    $header = [
      $this->t('Label'),
      $this->t('IdP ID'),
      $this->t('Entity ID'),
      $this->t('Status'),
      $this->t('Operations'),
    ];

    $rows = [];
    $config_factory = $this->configFactory();
    $idp_configs = $config_factory->listAll('drupal_saml_bridge.idp.');

    foreach ($idp_configs as $config_name) {
      $idp_config = $config_factory->get($config_name);
      $idp_id = substr($config_name, strlen('drupal_saml_bridge.idp.'));

      $operations = [
        'edit' => Link::fromTextAndUrl(
          $this->t('Edit'),
          Url::fromRoute('drupal_saml_bridge.idp_edit', ['idp' => $idp_id])
        ),
        'test' => Link::fromTextAndUrl(
          $this->t('Test'),
          Url::fromRoute('drupal_saml_bridge.test_connection', ['idp' => $idp_id])
        ),
        'delete' => Link::fromTextAndUrl(
          $this->t('Delete'),
          Url::fromRoute('drupal_saml_bridge.idp_delete', ['idp' => $idp_id])
        ),
      ];

      $rows[] = [
        $idp_config->get('label') ?? $idp_id,
        $idp_id,
        $idp_config->get('entity_id') ?? $this->t('Not configured'),
        $idp_config->get('enabled') ? $this->t('Enabled') : $this->t('Disabled'),
        [
          'data' => [
            '#type' => 'operations',
            '#links' => $operations,
          ],
        ],
      ];
    }

    if (empty($rows)) {
      $rows[] = [
        [
          'data' => $this->t('No Identity Providers configured yet.'),
          'colspan' => 5,
        ],
      ];
    }

    $build['table'] = [
      '#type' => 'table',
      '#header' => $header,
      '#rows' => $rows,
      '#empty' => $this->t('No Identity Providers configured.'),
    ];

    $build['add_link'] = [
      '#type' => 'link',
      '#title' => $this->t('Add Identity Provider'),
      '#url' => Url::fromRoute('drupal_saml_bridge.idp_add'),
      '#attributes' => [
        'class' => ['button', 'button--primary'],
      ],
    ];

    return $build;
  }

  /**
   * Test connection to an Identity Provider.
   *
   * @param string $idp
   *   The IdP ID.
   *
   * @return array
   *   Render array.
   */
  public function testConnection($idp) {
    $config = $this->config("drupal_saml_bridge.idp.{$idp}");

    if (!$config->get('enabled')) {
      $this->messenger()->addWarning($this->t('This Identity Provider is currently disabled.'));
    }

    $build = [];

    $build['info'] = [
      '#type' => 'item',
      '#markup' => $this->t('<h2>Test Connection: @label</h2>', [
        '@label' => $config->get('label'),
      ]),
    ];

    $build['details'] = [
      '#type' => 'details',
      '#title' => $this->t('IdP Configuration'),
      '#open' => TRUE,
    ];

    $build['details']['config'] = [
      '#type' => 'markup',
      '#markup' => '<dl>' .
        '<dt>' . $this->t('Entity ID') . '</dt><dd>' . $config->get('entity_id') . '</dd>' .
        '<dt>' . $this->t('SSO URL') . '</dt><dd>' . $config->get('sso_url') . '</dd>' .
        '<dt>' . $this->t('SLO URL') . '</dt><dd>' . ($config->get('slo_url') ?? $this->t('Not configured')) . '</dd>' .
        '</dl>',
    ];

    $build['test_login'] = [
      '#type' => 'link',
      '#title' => $this->t('Initiate Test Login'),
      '#url' => Url::fromRoute('drupal_saml_bridge.login', [], [
        'query' => ['idp' => $idp, 'destination' => '/admin/config/people/saml/idp'],
      ]),
      '#attributes' => [
        'class' => ['button', 'button--primary'],
        'target' => '_blank',
      ],
    ];

    $build['back_link'] = [
      '#type' => 'link',
      '#title' => $this->t('Back to IdP list'),
      '#url' => Url::fromRoute('drupal_saml_bridge.idp_list'),
    ];

    return $build;
  }

}
