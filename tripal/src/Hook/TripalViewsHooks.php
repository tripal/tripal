<?php

namespace Drupal\tripal\Hook;

use Drupal\Core\Hook\Attribute\Hook;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\views\ViewEntityInterface;
use Drupal\views\ViewsConfigUpdater;
use Drupal\views\ViewExecutable;
use Drupal\views\Plugin\views\query\QueryPluginBase;
use Drupal\tripal\Access\TripalEntityAccessControlHandler;

/**
 * Hook implementations for the Tripal module.
 *
 * This class contains hook implementations related to Drupal views.
 */
class TripalViewsHooks {

  use StringTranslationTrait;

  /**
   * Implements hook_views_data().
   */
  #[Hook('views_data')]
  public function viewsData(): array {
    $data = [];

    // Job Management System.
    $this->tripalViewsDataJobs($data);

    // Publication Search Queries.
    $this->tripalViewsPubSearchQueries($data);

    return $data;
  }

  /**
   * Implements hook_views_pre_render().
   *
   * Adds custom css library defined by Tripal to Drupal views.
   */
  #[Hook('views_pre_render')]
  public function viewsPreRender(ViewExecutable $view) {
    // Only applies to views with base table 'tripal_entity'.
    if ($view->storage->get('base_table') === 'tripal_entity') {
      $view->element['#attached']['library'][] = 'tripal/tripal-entity-views';
    }
  }

  /**
   * Implements hook_ENTITY_TYPE_presave().
   *
   * A new views 'class' setting was introduced in Drupal 11.2, but it has
   * not been added to our yaml views configurations so that we maintain
   * backward compatibility. We do the update here before Drupal does it
   * in order to avoid a deprecation notice in unit tests.
   * This hook will do nothing for Drupal <11.2.
   */
  #[Hook('view_presave')]
  public function viewPresave(ViewEntityInterface $view): void {
    /** @var \Drupal\views\ViewsConfigUpdater $config_updater */
    $config_updater = \Drupal::classResolver(ViewsConfigUpdater::class);
    if (method_exists($config_updater, 'processTableCssClassUpdate')) {
      $config_updater->setDeprecationsEnabled(FALSE);
      $config_updater->processTableCssClassUpdate($view);
    }
  }

  /**
   * Implements hook_views_query_alter().
   *
   * Adds a where clause to any view showing Tripal Content which
   * restricts the results to Tripal Content Types that the current
   * user has permission to view.
   */
  #[Hook('views_query_alter')]
  public function viewsQueryAlter(ViewExecutable $view, QueryPluginBase $query) {
    // Only alter the views with base table 'tripal_entity'.
    if ($view->storage->get('base_table') !== 'tripal_entity') {
      return;
    }

    // Get the current user account.
    $account = \Drupal::currentUser();

    // Ensure that the Tripal Content Admin permission bypasses
    // the following permissions.
    if ($account->hasPermission('administer tripal content')) {
      return;
    }

    // Only alter the view if using the Tripal Content Views Access plugin.
    if ($view->display_handler->getPlugin('access')->getPluginId() !== 'tripal_content_views_access') {
      return;
    }

    $permissions = TripalEntityAccessControlHandler::getTripalContentPermissionsList('view');

    // Determine which entity types the user has permission to view.
    $allowed_types = [];
    foreach ($permissions as $permission) {
      if (preg_match('/^view\s+(?:own|all)\s+(.+)\s+content$/i', $permission, $m)) {
        $entity_id = $m[1];
      }
      if ($account->hasPermission($permission)) {
        $allowed_types[] = $entity_id;
      }
    }

    $query->addWhere('AND', "tripal_entity.type", $allowed_types, 'IN');
  }

  /**
   * Provides the data array for the tripal job management system.
   *
   * @param array &$data
   *   Tripal views data array that will be updated.
   *
   * @return void
   *   No return value, modifies $data directly.
   */
  protected function tripalViewsDataJobs(array &$data): void {

    $data['tripal_jobs'] = [];
    $data['tripal_jobs']['table'] = [];
    $data['tripal_jobs']['table']['group'] = $this->t('Tripal Jobs');
    $data['tripal_jobs']['table']['provider'] = 'tripal';
    $data['tripal_jobs']['table']['base'] = [
      'field' => 'job_id',
      'title' => $this->t('Tripal Jobs'),
      'help' => $this->t('The Job Management system for Tripal.'),
      'weight' => 10,
    ];
    $data['tripal_jobs']['table']['join'] = [
      'users' => [
        'left_field' => 'uid',
        'field' => 'uid',
      ],
      'user_field_data' => [
        'left_field' => 'uid',
        'field' => 'uid',
      ],
    ];

    // Job ID.
    $data['tripal_jobs']['job_id'] = [
      'title' => $this->t('Job ID'),
      'help' => $this->t('The job primary key.'),
      'field' => [
        'id' => 'numeric',
      ],
      'filter' => [
        'id' => 'numeric',
      ],
      'sort' => [
        'id' => 'standard',
      ],
      'argument' => [
        'id' => 'numeric',
      ],
    ];

    // User ID: Submitter.
    $data['tripal_jobs']['uid'] = [
      'title' => $this->t('Job Submitter'),
      'help' => $this->t('The user who submitted the job.'),
      'relationship' =>
        [
          // The name of the table to join with.
          'base' => 'users_field_data',
          // The name of the field on the joined table.
          'base field' => 'uid',
          'id' => 'standard',
          'label' => $this->t('Submitter'),
          'title' => $this->t('Submitter'),
          'help' => $this->t('The user who submitted the job'),
        ],
    ];

    // Job Name.
    $data['tripal_jobs']['job_name'] = [
      'title' => $this->t('Job Name'),
      'help' => $this->t('The name of the job.'),
      'field' => [
        'id' => 'standard',
      ],
      'sort' => [
        'id' => 'standard',
      ],
      'filter' => [
        'id' => 'string',
      ],
      'argument' => [
        'id' => 'string',
      ],
    ];

    // Module Name.
    $data['tripal_jobs']['modulename'] = [
      'title' => $this->t('Module Name'),
      'help' => $this->t('The name of the module that submitted the job.'),
      'field' => [
        'id' => 'standard',
      ],
      'sort' => [
        'id' => 'standard',
      ],
      'filter' => [
        'id' => 'string',
      ],
      'argument' => [
        'id' => 'string',
      ],
    ];

    // Callback.
    $data['tripal_jobs']['callback'] = [
      'title' => $this->t('Callback'),
      'help' => $this->t('The callback executed when the job runs.'),
      'field' => [
        'id' => 'standard',
      ],
      'sort' => [
        'id' => 'standard',
      ],
      'filter' => [
        'id' => 'string',
      ],
      'argument' => [
        'id' => 'string',
      ],
    ];

    // Arguments.
    $data['tripal_jobs']['arguments'] = [
      'title' => $this->t('Arguments'),
      'help' => $this->t('Any arguments passed to the callback.'),
      'field' => [
        'id' => 'standard',
      ],
      'sort' => [
        'id' => 'standard',
      ],
      'filter' => [
        'id' => 'string',
      ],
      'argument' => [
        'id' => 'string',
      ],

    ];

    // Progress.
    $data['tripal_jobs']['progress'] = [
      'title' => $this->t('Progress'),
      'help' => $this->t('The current progress of the job.'),
      'field' => [
        'id' => 'numeric',
      ],
      'filter' => [
        'id' => 'numeric',
      ],
      'sort' => [
        'id' => 'standard',
      ],
      'argument' => [
        'id' => 'numeric',
      ],
    ];

    // Status.
    $data['tripal_jobs']['status'] = [
      'title' => $this->t('Status'),
      'help' => $this->t('The current status of the job.'),
      'field' => [
        'id' => 'standard',
      ],
      'sort' => [
        'id' => 'standard',
      ],
      'filter' => [
        'id' => 'string',
      ],
      'argument' => [
        'id' => 'string',
      ],
      'argument' => [
        'id' => 'string',
      ],
    ];

    // Submit Data.
    $data['tripal_jobs']['submit_date'] = [
      'title' => $this->t('Submit Date'),
      'help' => $this->t('The date the job was submitted.'),
      'field' => [
        'id' => 'date',
      ],
      'sort' => [
        'id' => 'date',
      ],
      'filter' => [
        'id' => 'date',
      ],
      'argument' => [
        'id' => 'date',
      ],
    ];

    // Start Time.
    $data['tripal_jobs']['start_time'] = [
      'title' => $this->t('Start Time'),
      'help' => $this->t('The time the job started.'),
      'field' => [
        'id' => 'date',
      ],
      'sort' => [
        'id' => 'date',
      ],
      'filter' => [
        'id' => 'date',
      ],
      'argument' => [
        'id' => 'date',
      ],
    ];

    // End Time.
    $data['tripal_jobs']['end_time'] = [
      'title' => $this->t('End Time'),
      'help' => $this->t('The time the job ended.'),
      'field' => [
        'id' => 'date',
      ],
      'sort' => [
        'id' => 'date',
      ],
      'filter' => [
        'id' => 'date',
      ],
      'argument' => [
        'id' => 'date',
      ],
    ];

    // Error Message.
    $data['tripal_jobs']['error_msg'] = [
      'title' => $this->t('Error Message'),
      'help' => $this->t('A short description of any error the job might have had.'),
      'field' => [
        'id' => 'standard',
      ],
      'sort' => [
        'id' => 'standard',
      ],
      'filter' => [
        'id' => 'string',
      ],
      'argument' => [
        'id' => 'string',
      ],
    ];

    // Unix Pid of the job.
    $data['tripal_jobs']['pid'] = [
      'title' => $this->t('Job PID'),
      'help' => $this->t('The Unix PID of the job.'),
      'field' => [
        'id' => 'numeric',
      ],
      'filter' => [
        'id' => 'numeric',
      ],
      'sort' => [
        'id' => 'standard',
      ],
      'argument' => [
        'id' => 'numeric',
      ],
    ];

    // Priority.
    $data['tripal_jobs']['priority'] = [
      'title' => $this->t('Priority'),
      'help' => $this->t('The priority of this job.'),
      'field' => [
        'id' => 'numeric',
      ],
      'filter' => [
        'id' => 'numeric',
      ],
      'sort' => [
        'id' => 'standard',
      ],
      'argument' => [
        'id' => 'numeric',
      ],
    ];
  }

  /**
   * Provides the data array for the tripal pub search queries.
   *
   * @param array &$data
   *   Tripal views data array that will be updated.
   *
   * @return void
   *   No return value, modifies $data directly.
   */
  protected function tripalViewsPubSearchQueries(array &$data): void {
    $data['tripal_pub_library_query'] = [];
    $data['tripal_pub_library_query']['table'] = [];
    $data['tripal_pub_library_query']['table']['group'] = $this->t('Publication Search Queries');
    // $data['pub_search_queries']['table']['provider'] = 'tripal';
    $data['tripal_pub_library_query']['table']['base'] = [
      'field' => 'pub_library_query_id',
      'title' => $this->t('Publication Library Query'),
      'help' => $this->t('Publication Library Query Management system for Tripal.'),
      'weight' => 10,
    ];

    $data['tripal_pub_library_query']['pub_library_query_id'] = [
      'title' => $this->t('Publication Library Query ID'),
      'help' => $this->t('The query primary key.'),
      'field' => [
        'id' => 'numeric',
      ],
      'filter' => [
        'id' => 'numeric',
      ],
      'sort' => [
        'id' => 'standard',
      ],
      'argument' => [
        'id' => 'numeric',
      ],
    ];

    $data['tripal_pub_library_query']['name'] = [
      'title' => $this->t('Importer Name'),
      'help' => $this->t('The publication query name'),
      'field' => [
        'id' => 'standard',
      ],
      'sort' => [
        'id' => 'standard',
      ],
      'filter' => [
        'id' => 'string',
      ],
      'argument' => [
        'id' => 'string',
      ],
    ];

    $data['tripal_pub_library_query']['criteria'] = [
      'title' => $this->t('Criteria'),
      'help' => $this->t("The publication query criteria - label must be either 'database' or 'search string'."),
      'field' => [
        'id' => 'criteria',
      ],
      'sort' => [
        'id' => 'standard',
      ],
      'filter' => [
        'id' => 'string',
      ],
      'argument' => [
        'id' => 'string',
      ],
    ];

    $data['tripal_pub_library_query']['disabled'] = [
      'title' => $this->t('Disabled'),
      'help' => $this->t('Disabled option'),
      'field' => [
        'id' => 'disabled',
      ],
      'filter' => [
        'id' => 'boolean',
      ],
      'sort' => [
        'id' => 'standard',
      ],
      'argument' => [
        'id' => 'string',
      ],
    ];

    $data['tripal_pub_library_query']['do_contact'] = [
      'title' => $this->t('Create Contact'),
      'help' => $this->t('Create Contact option'),
      'field' => [
        'id' => 'do_contact',
      ],
      'filter' => [
        'id' => 'boolean',
      ],
      'sort' => [
        'id' => 'standard',
      ],
      'argument' => [
        'id' => 'string',
      ],
    ];

  }

}
