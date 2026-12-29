<?php

/**
 * @package   yii2-grid
 * @author    Kartik Visweswaran <kartikv2@gmail.com>
 * @copyright Copyright &copy; Kartik Visweswaran, Krajee.com, 2014 - 2023
 * @version   3.5.3
 */

namespace kartik\grid\controllers;

use Yii;
use yii\base\InvalidConfigException;
use yii\filters\AccessControl;
use yii\filters\VerbFilter;
use yii\helpers\Json;
use yii\web\BadRequestHttpException;
use yii\web\Controller;
use yii\web\Response;
use kartik\base\Config;
use kartik\grid\GridView;
use kartik\mpdf\Pdf;
use kartik\grid\Module;

/**
 * ExportController manages actions for downloading the [[GridView]] tabular content in various export formats.
 *
 * @author Kartik Visweswaran <kartikv2@gmail.com>
 * @since 1.0
 */
class ExportController extends Controller
{
    /**
     * @inheritdoc
     */
    public function behaviors()
    {
        $module = $this->module;

        return [
            'access' => [
                'class' => AccessControl::class,
                'only' => ['download'],
                'rules' => $module instanceof Module ? $module->exportAccessRules : [
                    [
                        'allow' => true,
                        'roles' => ['@'],
                    ],
                ],
            ],
            'verbs' => [
                'class' => VerbFilter::class,
                'actions' => [
                    'download' => ['POST'],
                ],
            ],
        ];
    }

    /**
     * Download the exported file
     *
     * @return mixed
     * @throws InvalidConfigException
     */
    public function actionDownload()
    {
        /**
         * @var Module $module
         */
        $request = Yii::$app->request;
        $moduleId = $request->post('module_id', Module::MODULE);
        $type = $request->post('export_filetype', 'html');
        $name = $request->post('export_filename', Yii::t('kvgrid', 'export'));
        $content = $request->post('export_content', Yii::t('kvgrid', 'No data found'));
        $mime = $request->post('export_mime', 'text/plain');
        $encoding = $request->post('export_encoding', 'utf-8');
        $bom = $request->post('export_bom', 1);
        $hashConfig = $request->post('hash_export_config', 0);
        $config = $request->post('export_config', '{}');
        $oldHash = $request->post('export_hash');
        if (!is_string($moduleId) || !is_string($type) || !is_string($name) ||
            !is_string($content) || !is_string($mime) || !is_string($encoding) || !is_string($config) ||
            !is_string($oldHash) || !is_scalar($bom) || !is_scalar($hashConfig)
        ) {
            throw new BadRequestHttpException('Invalid export request.');
        }
        $module = Config::getModule($moduleId, Module::class);
        $hashConfig = empty($hashConfig) ? 0 : 1;
        $cfg = empty($hashConfig) ? '' : $config;
        $allowedTypes = [
            GridView::CSV,
            GridView::HTML,
            GridView::TEXT,
            GridView::EXCEL,
            GridView::JSON,
            GridView::PDF,
        ];
        if (!in_array($type, $allowedTypes, true) || preg_match('/[\r\n]/', $name.$mime.$encoding)) {
            throw new BadRequestHttpException('Invalid export request.');
        }
        $newData = $moduleId.$name.$mime.$encoding.$bom.$hashConfig.$cfg;
        $security = Yii::$app->security;
        $salt = $module->exportEncryptSalt;
        $newHash = $security->hashData($newData, $salt);
        if (!$security->validateData($oldHash, $salt) || !hash_equals($newHash, $oldHash)) {
            throw new BadRequestHttpException('Invalid export signature.');
        }
        if ($type == GridView::PDF) {
            if ($hashConfig !== '1' && $hashConfig !== 1) {
                throw new BadRequestHttpException('PDF export configuration must be signed.');
            }
            $config = $this->validatePDFConfig(Json::decode($config));

            return $this->generatePDF($content, $this->sanitizeFilename($name).'.pdf', $config);
        } elseif ($type == GridView::CSV || $type == GridView::TEXT) {
            if ($encoding != 'utf-8') {
                $content = mb_convert_encoding($content, $encoding, 'utf-8');
            } elseif ($bom) {
                $content = chr(239).chr(187).chr(191).$content; // add BOM
            }
        }
        $this->setHttpHeaders($type, $this->sanitizeFilename($name), $mime, $encoding);

        return $content;
    }

    /**
     * Generates the PDF file
     *
     * @param  string  $content  the file content
     * @param  string  $filename  the file name
     * @param  array  $config  the configuration for yii2-mpdf component
     *
     * @return Response
     */
    protected function generatePDF($content, $filename, $config = [])
    {
        unset($config['contentBefore'], $config['contentAfter']);
        $config['destination'] = Pdf::DEST_BROWSER;
        $config['filename'] = $filename;
        $config['methods']['SetAuthor'] = [Yii::t('kvgrid', 'Krajee Solutions')];
        $config['methods']['SetCreator'] = [Yii::t('kvgrid', 'Krajee Yii2 Grid Export Extension')];
        $config['content'] = $content;
        $pdf = new Pdf($config);

        return $pdf->render();
    }

    /**
     * Validates PDF options that must never be controlled by an export request.
     *
     * @param mixed $config the decoded PDF configuration
     *
     * @return array
     *
     * @throws BadRequestHttpException
     */
    protected function validatePDFConfig($config)
    {
        if (!is_array($config)) {
            throw new BadRequestHttpException('Invalid PDF export configuration.');
        }
        $allowedOptions = [
            'mode',
            'format',
            'defaultFontSize',
            'defaultFont',
            'marginLeft',
            'marginRight',
            'marginTop',
            'marginBottom',
            'marginHeader',
            'marginFooter',
            'orientation',
            'cssFile',
            'cssInline',
        ];
        if (array_diff(array_keys($config), $allowedOptions)) {
            throw new BadRequestHttpException('Invalid PDF export configuration.');
        }

        return $config;
    }

    /**
     * Sanitizes a download filename while preserving the existing base-name behavior.
     *
     * @param mixed $name the requested filename
     *
     * @return string
     */
    protected function sanitizeFilename($name)
    {
        $name = basename((string)$name);
        $name = preg_replace('/[^a-zA-Z0-9_-]+/', '-', $name);

        return trim($name, '-_') ?: 'export';
    }

    /**
     * Sets the HTTP headers needed by file download action.
     *
     * @param  string  $type  the file type
     * @param  string  $name  the file name
     * @param  string  $mime  the mime time for the file
     * @param  string  $encoding  the encoding for the file content
     */
    protected function setHttpHeaders($type, $name, $mime, $encoding = 'utf-8')
    {
        $response = Yii::$app->response;
        $response->format = Response::FORMAT_RAW;
        $headers = $response->getHeaders();
        $headers->set('Content-Type', "{$mime}; charset={$encoding}");
        $headers->set('Content-Transfer-Encoding', $encoding);
        $headers->set('Cache-Control', 'public, must-revalidate, max-age=0');
        $headers->set('Pragma', 'public');
        $headers->set('Expires', 'Sat, 26 Jul 1997 05:00:00 GMT');
        $headers->set('Last-Modified', gmdate('D, d M Y H:i:s').' GMT');
        $headers->set('Content-Disposition', "attachment; filename={$name}.{$type}");
    }
}
