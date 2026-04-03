<?php

namespace Hamaka\GridFieldChart;

use SilverStripe\Core\Injector\Injectable;
use SilverStripe\Forms\GridField\AbstractGridFieldComponent;
use SilverStripe\Forms\GridField\GridField;
use SilverStripe\Forms\GridField\GridField_HTMLProvider;
use SilverStripe\ORM\DataObject;
use SilverStripe\ORM\DB;
use SilverStripe\View\ArrayData;

class GridFieldUPlotGraph extends AbstractGridFieldComponent implements GridField_HTMLProvider
{
    use Injectable;

    private string $sTargetFragment;
    private string $sSeriesLabel;
    private ?string $sSumField;
    private int $iDaysBack;
    private string $sDateField;
    private array $aExtraFilters;
    private string $sStrokeColor;
    private string $sFillColor;

    public function __construct(
        string $sTargetFragment = 'before',
        string $sSeriesLabel = 'Records',
        ?string $sSumField = null,
        int $iDaysBack = 30,
        string $sDateField = 'Created',
        array $aExtraFilters = [],
        string $sStrokeColor = '#004e7f',
        string $sFillColor = 'rgba(0,78,127,0.1)',
    ) {
        $this->sTargetFragment = $sTargetFragment;
        $this->sSeriesLabel    = $sSeriesLabel;
        $this->sSumField       = $sSumField;
        $this->iDaysBack       = $iDaysBack;
        $this->sDateField      = $sDateField;
        $this->aExtraFilters   = $aExtraFilters;
        $this->sStrokeColor    = $sStrokeColor;
        $this->sFillColor      = $sFillColor;
    }

    public function setTargetFragment(string $sTargetFragment): static
    {
        $this->sTargetFragment = $sTargetFragment;
        return $this;
    }

    public function setSeriesLabel(string $sSeriesLabel): static
    {
        $this->sSeriesLabel = $sSeriesLabel;
        return $this;
    }

    public function setSumField(?string $sSumField): static
    {
        $this->sSumField = $sSumField;
        return $this;
    }

    public function setDaysBack(int $iDaysBack): static
    {
        $this->iDaysBack = $iDaysBack;
        return $this;
    }

    public function setDateField(string $sDateField): static
    {
        $this->sDateField = $sDateField;
        return $this;
    }

    public function setExtraFilters(array $aExtraFilters): static
    {
        $this->aExtraFilters = $aExtraFilters;
        return $this;
    }

    public function setStrokeColor(string $sStrokeColor): static
    {
        $this->sStrokeColor = $sStrokeColor;
        return $this;
    }

    public function setFillColor(string $sFillColor): static
    {
        $this->sFillColor = $sFillColor;
        return $this;
    }

    public function getHTMLFragments($gridField): array
    {
        $sModelClass  = $gridField->getModelClass();
        $sTableName   = DataObject::getSchema()->tableName($sModelClass);
        $sContainerId = 'js-uplot-graph-' . $gridField->getName();

        $aData = $this->fetchData($sTableName);

        $sContainerHTML = ArrayData::create(['ContainerId' => $sContainerId])
            ->renderWith('Hamaka/GridFieldChart/GridFieldUPlotGraph');

        return [
            $this->sTargetFragment => $sContainerHTML . $this->buildScript($sContainerId, $aData),
        ];
    }

    private function fetchData(string $sTableName): array
    {
        $sAggregate = $this->sSumField !== null
            ? 'SUM("' . $this->sSumField . '")'
            : 'COUNT(*)';

        $aWhere  = ['"' . $this->sDateField . '" >= DATE_SUB(NOW(), INTERVAL ' . $this->iDaysBack . ' DAY)'];
        $aParams = [];

        foreach ($this->aExtraFilters as $sKey => $sValue) {
            $aWhere[]  = '"' . $sKey . '" = ?';
            $aParams[] = $sValue;
        }

        $sSQL = sprintf(
            'SELECT DATE("%s") AS "date", %s AS "value" FROM "%s" WHERE %s GROUP BY DATE("%s") ORDER BY DATE("%s") ASC',
            $this->sDateField,
            $sAggregate,
            $sTableName,
            implode(' AND ', $aWhere),
            $this->sDateField,
            $this->sDateField,
        );

        $aRows = [];
        foreach (DB::prepared_query($sSQL, $aParams) as $aRow) {
            $aRows[] = $aRow;
        }

        return $aRows;
    }

    private function buildScript(string $sContainerId, array $aData): string
    {
        $aTimestamps = [];
        $aValues     = [];

        foreach ($aData as $aRow) {
            $aTimestamps[] = strtotime($aRow['date']);
            $aValues[]     = (float) $aRow['value'];
        }

        $sTimestamps = json_encode($aTimestamps);
        $sValues     = json_encode($aValues);
        $sLabel      = json_encode($this->sSeriesLabel);
        $sStroke     = json_encode($this->sStrokeColor);
        $sFill       = json_encode($this->sFillColor);

        return <<<HTML
<link rel="stylesheet" href="https://unpkg.com/uplot/dist/uPlot.min.css">
<script>
(function () {
    function init() {
        var el = document.getElementById('$sContainerId');
        if (!el) return;
        new uPlot(
            {
                width: el.offsetWidth || 800,
                height: 200,
                series: [
                    {},
                    {
                        label: $sLabel,
                        stroke: $sStroke,
                        fill: $sFill,
                    }
                ],
                axes: [
                    {
                        values: function (u, vals) {
                            return vals.map(function (v) {
                                return new Date(v * 1000).toLocaleDateString();
                            });
                        }
                    },
                    {}
                ]
            },
            [$sTimestamps, $sValues],
            el
        );
    }

    if (typeof uPlot !== 'undefined') {
        init();
    } else {
        var s = document.createElement('script');
        s.src = 'https://unpkg.com/uplot/dist/uPlot.iife.min.js';
        s.onload = init;
        document.head.appendChild(s);
    }
}());
</script>
HTML;
    }
}
