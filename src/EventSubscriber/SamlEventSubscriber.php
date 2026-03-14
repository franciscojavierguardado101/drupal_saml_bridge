<?php

namespace Drupal\drupal_saml_bridge\EventSubscriber;

use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Drupal\drupal_saml_bridge\Event\SamlAuthenticationEvent;
use Drupal\Core\Logger\LoggerChannelFactoryInterface;

/**
 * Event subscriber for SAML events.
 */
class SamlEventSubscriber implements EventSubscriberInterface {

  /**
   * The logger.
   *
   * @var \Psr\Log\LoggerInterface
   */
  protected $logger;

  /**
   * Constructs a SamlEventSubscriber object.
   *
   * @param \Drupal\Core\Logger\LoggerChannelFactoryInterface $logger_factory
   *   The logger factory.
   */
  public function __construct(LoggerChannelFactoryInterface $logger_factory) {
    $this->logger = $logger_factory->get('drupal_saml_bridge');
  }

  /**
   * {@inheritdoc}
   */
  public static function getSubscribedEvents() {
    return [
      SamlAuthenticationEvent::EVENT_NAME => ['onAuthentication', 0],
    ];
  }

  /**
   * React to SAML authentication event.
   *
   * @param \Drupal\drupal_saml_bridge\Event\SamlAuthenticationEvent $event
   *   The authentication event.
   */
  public function onAuthentication(SamlAuthenticationEvent $event) {
    $this->logger->info('SAML authentication event: NameID @name_id from IdP @idp', [
      '@name_id' => $event->getNameId(),
      '@idp' => $event->getIdpId(),
    ]);

    // Log attribute count for debugging.
    $attributes = $event->getAttributes();
    $this->logger->debug('Received @count SAML attributes', [
      '@count' => count($attributes),
    ]);
  }

}
