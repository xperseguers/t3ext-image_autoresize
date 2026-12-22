<?php

defined('TYPO3') || die();

$typo3Version = (new \TYPO3\CMS\Core\Information\Typo3Version())->getMajorVersion();
return [
    'ctrl' => [
        'title' => 'Options',
        'label' => 'title',
        'hideTable' => true,
    ],
    'columns' => [
        'directories' => [
            'label' => 'LLL:EXT:image_autoresize/Resources/Private/Language/locallang_tca.xlf:tx_imageautoresize.directories',
            'description' => 'LLL:EXT:image_autoresize/Resources/Private/Language/locallang_tca.xlf:tx_imageautoresize.directories.description',
            'config' => [
                'type' => 'input',
                'size' => 50,
                'max' => 255,
                'eval' => 'trim',
                'required' => true,
            ],
        ],
        'file_types' => [
            'label' => 'LLL:EXT:image_autoresize/Resources/Private/Language/locallang_tca.xlf:tx_imageautoresize.file_types',
            'config' => [
                'type' => 'select',
                'renderType' => 'selectMultipleSideBySide',
                'itemsProcFunc' => \Causal\ImageAutoresize\Tca\Graphics::class . '->getImageFileExtensions',
                'minitems' => 0,
                'maxitems' => 20,
                'size' => 6,
                'multiple' => false,
            ],
        ],
        'threshold' => [
            'label' => 'LLL:EXT:image_autoresize/Resources/Private/Language/locallang_tca.xlf:tx_imageautoresize.threshold',
            'description' => 'LLL:EXT:image_autoresize/Resources/Private/Language/locallang_tca.xlf:tx_imageautoresize.threshold.description',
            'config' => [
                'type' => 'input',
                'size' => 10,
                'max' => 10,
                'eval' => 'trim',
                'required' => true,
            ],
        ],
        'max_width' => [
            'label' => 'LLL:EXT:image_autoresize/Resources/Private/Language/locallang_tca.xlf:tx_imageautoresize.max_width',
            'config' => [
                'type' => 'number',
                'range' => [
                    'lower' => 100,
                ],
                'default' => 0,
                'required' => true,
            ],
        ],
        'max_height' => [
            'label' => 'LLL:EXT:image_autoresize/Resources/Private/Language/locallang_tca.xlf:tx_imageautoresize.max_height',
            'config' => [
                'type' => 'number',
                'range' => [
                    'lower' => 100,
                ],
                'default' => 0,
                'required' => true,
            ],
        ],
        'max_size' => [
            'label' => 'LLL:EXT:image_autoresize/Resources/Private/Language/locallang_tca.xlf:tx_imageautoresize.max_size',
            'description' => 'LLL:EXT:image_autoresize/Resources/Private/Language/locallang_tca.xlf:tx_imageautoresize.max_size.description',
            'config' => [
                'type' => 'input',
                'size' => 10,
                'max' => 10,
                'eval' => 'trim',
            ],
        ],
        'auto_orient' => [
            'label' => 'LLL:EXT:image_autoresize/Resources/Private/Language/locallang_tca.xlf:tx_imageautoresize.auto_orient',
            'description' => 'LLL:EXT:image_autoresize/Resources/Private/Language/locallang_tca.xlf:tx_imageautoresize.auto_orient.description',
            'config' => [
                'type' => 'check',
            ],
        ],
        'keep_metadata' => [
            'label' => 'LLL:EXT:image_autoresize/Resources/Private/Language/locallang_tca.xlf:tx_imageautoresize.keep_metadata',
            'description' => 'LLL:EXT:image_autoresize/Resources/Private/Language/locallang_tca.xlf:tx_imageautoresize.keep_metadata.description',
            'config' => [
                'type' => 'check',
            ],
        ],
        'resize_png_with_alpha' => [
            'label' => 'LLL:EXT:image_autoresize/Resources/Private/Language/locallang_tca.xlf:tx_imageautoresize.resize_png_with_alpha',
            'description' => 'LLL:EXT:image_autoresize/Resources/Private/Language/locallang_tca.xlf:tx_imageautoresize.resize_png_with_alpha.description',
            'config' => [
                'type' => 'check',
            ],
        ],
        'skip_c2pa' => [
            'label' => 'LLL:EXT:image_autoresize/Resources/Private/Language/locallang_tca.xlf:tx_imageautoresize.skip_c2pa',
            'description' => 'LLL:EXT:image_autoresize/Resources/Private/Language/locallang_tca.xlf:tx_imageautoresize.skip_c2pa.description',
            'config' => [
                'type' => 'check',
            ],
        ],
        'conversion_mapping' => [
            'label' => 'LLL:EXT:image_autoresize/Resources/Private/Language/locallang_tca.xlf:tx_imageautoresize.conversion_mapping',
            'description' => 'LLL:EXT:image_autoresize/Resources/Private/Language/locallang_tca.xlf:tx_imageautoresize.conversion_mapping.description',
            'config' => [
                'type' => 'text',
                'cols' => 20,
                'rows' => 5,
                'eval' => 'trim',
            ],
        ],
        'rulesets' => [
            'label' => 'LLL:EXT:image_autoresize/Resources/Private/Language/locallang_tca.xlf:tx_imageautoresize.rulesets',
            'description' => 'LLL:EXT:image_autoresize/Resources/Private/Language/locallang_tca.xlf:tx_imageautoresize.rulesets.description',
            'config' => [
                'type' => 'flex',
                'ds' => $typo3Version >= 14
                    ? 'FILE:EXT:image_autoresize/Configuration/FlexForms/Rulesets.xml'
                    : [
                        'default' => 'FILE:EXT:image_autoresize/Configuration/FlexForms/Rulesets.xml',
                    ],
            ],
        ],
    ],
    'types' => [
        '0' => ['showitem' =>
            'directories,threshold,file_types,
			--palette--;LLL:EXT:frontend/Resources/Private/Language/locallang_ttc.xlf:ALT.imgDimensions;dimensions,
			--div--;LLL:EXT:image_autoresize/Resources/Private/Language/locallang_tca.xlf:tabs.options,
				auto_orient,keep_metadata,resize_png_with_alpha,skip_c2pa,conversion_mapping,
			--div--;LLL:EXT:image_autoresize/Resources/Private/Language/locallang_tca.xlf:tabs.rulesets,
				rulesets
		', ],
    ],
    'palettes' => [
        'dimensions' => ['showitem' => 'max_width,max_height,max_size'],
    ],
];
