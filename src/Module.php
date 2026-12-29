<?php

/**
 * @package   yii2-grid
 * @author    Kartik Visweswaran <kartikv2@gmail.com>
 * @copyright Copyright &copy; Kartik Visweswaran, Krajee.com, 2014 - 2023
 * @version   3.5.3
 */

namespace kartik\grid;

use Yii;
use yii\base\InvalidConfigException;

/**
 * This module allows global level configurations for the enhanced Krajee [[GridView]].
 *
 * Setup the module in your Yii configuration file with a name `gridview` as shown below. Refer the
 * [yii2-grid documentation](http://demos.krajee.com/grid#module) for details on the gridview module
 * configuration parameters supported.
 *
 * ```php
 * 'modules' => [
 *     'gridview' => [
 *          'class' => 'kartik\grid\Module',
 *          'downloadAction' => '/gridview/export/download' // your grid export download setting
 *     ]
 * ]
 * ```
 *
 * @author Kartik Visweswaran <kartikv2@gmail.com>
 * @since  1.0
 */
class Module extends \kartik\base\Module
{
    /**
     * The module name for Krajee gridview
     */
    const MODULE = "gridview";

    /**
     * @var string secret used to generate a hash string for export configuration. If omitted, the application's
     * cookie validation key is used.
     */
    public $exportEncryptSalt;

    /**
     * @var array access rules for the export download action
     */
    public $exportAccessRules = [
        [
            'allow' => true,
            'roles' => ['@'],
        ],
    ];

    /**
     * @var string|array the action (url) used for downloading exported file
     */
    public $downloadAction;

    /**
     * @inheritdoc
     */
    public function init()
    {
        parent::init();
        if (empty($this->exportEncryptSalt) && Yii::$app->has('request')) {
            $this->exportEncryptSalt = Yii::$app->request->cookieValidationKey;
        }
        if (!is_string($this->exportEncryptSalt) || strlen($this->exportEncryptSalt) < 32) {
            throw new InvalidConfigException(
                'The "exportEncryptSalt" module property must be configured with a secret of at least 32 characters.'
            );
        }
    }

    /**
     * @inheritdoc
     */
    protected $_msgCat = 'kvgrid';
}
