<?php

namespace Drupal\drupal_saml_bridge\Controller;

use Drupal\Core\Controller\ControllerBase;
use Drupal\drupal_saml_bridge\Service\MetadataGenerator;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\HttpFoundation\Response;

/**
 * Controller for SAML metadata endpoint.
 */
class MetadataController extends ControllerBase {

  /**
   * The metadata generator.
   *
   * @var \Drupal\drupal_saml_bridge\Service\MetadataGenerator
   */
  protected $metadataGenerator;

  /**
   * Constructs a MetadataController object.
   *
   * @param \Drupal\drupal_saml_bridge\Service\MetadataGenerator $metadata_generator
   *   The metadata generator.
   */
  public function __construct(MetadataGenerator $metadata_generator) {
    $this->metadataGenerator = $metadata_generator;
  }

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container) {
    return new static(
      $container->get('drupal_saml_bridge.metadata_generator')
    );
  }

  /**
   * Serve SP metadata XML.
   *
   * @return \Symfony\Component\HttpFoundation\Response
   *   The metadata response.
   */
  public function metadata(): Response {
    $xml = $this->metadataGenerator->generateMetadata();

    $response = new Response($xml);
    $response->headers->set('Content-Type', 'application/xml');
    $response->headers->set('Content-Disposition', 'attachment; filename="sp-metadata.xml"');

    return $response;
  }

}
