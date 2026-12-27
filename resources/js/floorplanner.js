/*
 * Floor planner widget
 *
 * Renders dining tables on a Konva stage. Tables can be dragged and rotated (unless in
 * preview mode); the stage position, zoom and table positions are saved through the
 * {alias}::onSaveState AJAX handler.
 *
 * Data attributes:
 * - data-control="floorplanner" - enables the widget on an element
 * - data-alias, data-dining-tables, data-dining-items, data-connector-widget-alias,
 *   data-item-connector-widget-alias, data-preview-mode
 *
 * JavaScript API:
 * - ti.widget.get(element, 'floorPlanner')
 */
;(function () {
    "use strict";

    class FloorPlanner {
        constructor(element, options) {
            this.el = element
            this.options = options

            this.computedStyle = window.getComputedStyle(document.documentElement)
            this.options.textOptions = Object.assign({}, this.options.textOptions, {
                fontFamily: this.computedStyle.getPropertyValue('--bs-font-sans-serif'),
                fill: this.computedStyle.getPropertyValue('--bs-body-color'),
            })

            this.el.classList.add('initialized')

            this.stage = null
            this.layer = null
            this.transformer = null
            this.transformerOptions = {}
            this.zoom = 1

            this.onControlClick = this.onControlClick.bind(this)
            this.onTabShown = this.onTabShown.bind(this)

            this.init()
            this.initKonva()
        }

        init() {
            this.el.addEventListener('click', this.onControlClick)
            document.addEventListener('shown.bs.tab', this.onTabShown)
        }

        dispose() {
            this.el.removeEventListener('click', this.onControlClick)
            document.removeEventListener('shown.bs.tab', this.onTabShown)

            if (this.stage) this.stage.destroy()
            this.el.classList.remove('initialized')

            ti.widget.forget(this.el, 'floorPlanner')

            this.stage = null
            this.layer = null
            this.transformer = null
            this.el = null
            this.options = null
        }

        initKonva() {
            const canvas = this.el.querySelector(this.options.canvasSelector)

            if (this.stage || !canvas || !ti.utils.isVisible(this.el))
                return

            const canvasStyle = window.getComputedStyle(canvas),
                canvasWidth = canvas.clientWidth - parseFloat(canvasStyle.paddingLeft) - parseFloat(canvasStyle.paddingRight)

            this.stage = new Konva.Stage({
                container: canvas,
                width: canvasWidth - this.options.tableVerticalPadding,
                height: this.options.canvasHeight,
                draggable: true,
            })

            this.layer = new Konva.Layer()
            this.stage.add(this.layer)

            this.createTables()
            this.createItems()

            this.stage.on('click', (event) => this.onClickStage(event))
                .on('mouseenter', () => {
                    this.stage.container().style.cursor = 'grab'
                })
                .on('mouseleave', () => {
                    this.stage.container().style.cursor = 'default'
                })
                .on('dragend', () => {
                    this.saveState()
                })

            this.loadState()

            this.layer.draw()
        }

        saveState() {
            const state = {stage: {}, groups: [], items: []}

            if (this.options.alias === undefined)
                return

            state.stage.x = this.stage.x()
            state.stage.y = this.stage.y()
            state.stage.scaleX = this.stage.scaleX()
            state.stage.scaleY = this.stage.scaleY()

            this.layer.getChildren((node) => node.getClassName() === 'Group').forEach((group) => {
                if (group.getAttr('isItem')) {
                    const shape = group.findOne('.item-shape')
                    state.items.push({
                        id: group.id(),
                        x: group.x(),
                        y: group.y(),
                        rotation: group.rotation(),
                        width: shape.getAttr('itemWidth'),
                        height: shape.getAttr('itemHeight'),
                    })
                    return
                }

                state.groups.push({
                    id: group.id(),
                    x: group.x(),
                    y: group.y(),
                    rotation: group.rotation(),
                })
            })

            ti.request(this.options.alias+'::onSaveState', {
                data: {state: JSON.stringify(state)},
            })
        }

        loadState() {
            const input = this.el.querySelector(this.options.dataInputSelector)
            let state

            try {
                state = JSON.parse(input ? input.value : '')
            } catch (ex) {
                return
            }

            if (!state)
                return

            this.stage.x(state.stage.x)
            this.stage.y(state.stage.y)
            this.stage.scaleX(state.stage.scaleX)
            this.stage.scaleY(state.stage.scaleY)

            if (!state.groups)
                return

            state.groups.forEach((groupState) => {
                const group = this.layer.findOne('#'+groupState.id)
                if (group) {
                    group.x(groupState.x)
                    group.y(groupState.y)
                    group.rotation(groupState.rotation)
                }
            })
        }

        createTables() {
            const diningTables = Object.values(this.options.diningTables || {})

            // Size every table first, so tables without a saved position get a grid cell big enough for any of them
            diningTables.forEach((diningTable) => {
                if (diningTable.shape === 'round') {
                    this.applyRoundLayout(diningTable)
                } else {
                    this.applyRectLayout(diningTable)
                }
            })

            const cellSize = this.defaultCellSize(diningTables)

            diningTables.forEach((diningTable, index) => {
                const position = diningTable.seatLayout || this.defaultTablePosition(diningTable, index, cellSize),
                    group = new Konva.Group({
                        id: 'group-'+diningTable.id,
                        x: position.x,
                        y: position.y,
                        rotation: diningTable.seatLayout ? diningTable.seatLayout.rotation : 0,
                        draggable: !this.options.previewMode,
                    })

                this.createTable(diningTable, group)
                this.createTableInfo(diningTable, group)

                group.on('click', (event) => this.onClickShape(event))
                    .on('mouseenter', () => {
                        this.stage.container().style.cursor = 'pointer'
                    })
                    .on('mouseleave', () => {
                        this.stage.container().style.cursor = 'grab'
                    })
                    .on('transformend', () => {
                        this.saveState()
                    })

                this.layer.add(group)
            })
        }

        // TableSelection::defaultCellSize() in PHP mirrors this, so the customer floor plan matches
        defaultCellSize(diningTables) {
            let largest = this.options.seatWidth

            diningTables.forEach((diningTable, index) => {
                const shape = diningTable.shapeLayout,
                    size = diningTable.shape === 'round' ? shape.width : Math.max(shape.width, shape.height)

                largest = index === 0 ? size : Math.max(largest, size)
            })

            return largest + (this.options.seatWidth * 2)
        }

        // The table's shape starts at the top left of its cell; cells fill rows across the canvas width
        defaultTablePosition(diningTable, index, cellSize) {
            const margin = this.options.seatWidth,
                columns = Math.max(1, Math.floor((this.options.canvasWidth - margin) / cellSize)),
                shapeOffset = diningTable.shape === 'round'
                    ? this.options.tableLayoutPadding - diningTable.shapeLayout.radius
                    : this.options.tableLayoutPadding

            return {
                x: margin + ((index % columns) * cellSize) - shapeOffset,
                y: margin + (Math.floor(index / columns) * cellSize) - shapeOffset,
            }
        }

        createItems() {
            const items = Object.values(this.options.diningItems || {})

            items.forEach((item, index) => {
                const layout = item.layout || {},
                    group = new Konva.Group({
                        id: 'item-'+item.id,
                        x: layout.x !== undefined ? layout.x : this.options.seatWidth * (index + 1),
                        y: layout.y !== undefined ? layout.y : this.options.canvasHeight - item.height - this.options.seatWidth,
                        rotation: layout.rotation || 0,
                        draggable: !this.options.previewMode,
                        isItem: true,
                    })

                group.add(this.createItemShape(item))
                group.add(this.createItemLabel(item))

                group.on('click', (event) => this.onClickShape(event))
                    .on('dblclick', (event) => this.onDoubleClickItem(event))
                    .on('mouseenter', () => {
                        this.stage.container().style.cursor = 'pointer'
                    })
                    .on('mouseleave', () => {
                        this.stage.container().style.cursor = 'grab'
                    })
                    .on('transformend', (event) => this.onItemTransformEnd(event))

                this.layer.add(group)
            })
        }

        createItemShape(item) {
            const options = {
                name: 'item-shape',
                id: 'item-shape-'+item.id,
                itemId: item.id,
                itemWidth: item.width,
                itemHeight: item.height,
                fill: this.options.itemColor,
                stroke: this.options.itemStrokeColor,
                strokeWidth: 1,
                dash: [6, 4],
            }

            if (item.shape === 'round') {
                return new Konva.Ellipse(Object.assign(options, {
                    x: item.width / 2,
                    y: item.height / 2,
                    radiusX: item.width / 2,
                    radiusY: item.height / 2,
                }))
            }

            return new Konva.Rect(Object.assign(options, {
                x: 0,
                y: 0,
                width: item.width,
                height: item.height,
                cornerRadius: 2,
            }))
        }

        createItemLabel(item) {
            return new Konva.Text(Object.assign({}, this.options.textOptions, {
                name: 'item-label',
                itemId: item.id,
                x: 0,
                y: (item.height / 2) - (this.options.textOptions.height / 2),
                width: item.width,
                padding: 0,
                text: item.name,
                fontStyle: 'italic',
            }))
        }

        applyRectLayout(diningTable) {
            const seats = {},
                seatCapacity = diningTable.capacity
            let width, height

            width = height = this.options.seatWidth

            if (seatCapacity === 2) {
                seats.top = seats.bottom = 1
            } else if (seatCapacity === 4) {
                seats.top = seats.bottom = seats.left = seats.right = 1
            } else if (seatCapacity > 2) {
                if ((seatCapacity % 2) === 0) {
                    seats.left = seats.right = 1
                    seats.top = seats.bottom = (seatCapacity - 2) / 2
                } else {
                    seats.left = 1
                    seats.top = seats.bottom = (seatCapacity - 1) / 2
                }

                width = (this.options.seatWidth * seats.top) + (this.options.seatSpacing * (seats.top - 1))
            } else {
                seats.left = 1
            }

            diningTable.shapeLayout = {
                id: 'table-'+diningTable.id,
                seats: seats,
                x: this.options.tableLayoutPadding,
                y: this.options.tableLayoutPadding,
                width: width + (this.options.tableHorizontalPadding * 2),
                height: height + (this.options.tableVerticalPadding * 2),
                cornerRadius: 4,
            }
        }

        applyRoundLayout(diningTable) {
            const seatCapacity = diningTable.capacity,
                seats = {round: seatCapacity},
                remaining = seatCapacity - 2
            let width = this.options.seatWidth

            if (seatCapacity > 2) {
                width = this.options.seatWidth * Math.round(remaining / 2)
            }

            width += (this.options.seatWidth / 2) * 2

            diningTable.shapeLayout = {
                id: 'table-'+diningTable.id,
                seats: seats,
                x: this.options.tableLayoutPadding,
                y: this.options.tableLayoutPadding,
                radius: width / 2,
                width: width,
            }
        }

        createTableInfo(diningTable, group) {
            const options = Object.assign({
                name: 'table-name',
                id: diningTable.id,
                x: this.options.tableLayoutPadding,
                y: (diningTable.shapeLayout.height / 2) - 7,
                text: diningTable.name,
                width: diningTable.shapeLayout.width,
            }, this.options.textOptions)

            if (diningTable.shape === 'round') {
                options.x = -diningTable.shapeLayout.radius
                options.y = -this.options.tableLayoutPadding
            }

            const tableName = new Konva.Text(options)
            group.add(tableName)

            if (diningTable.customerName) {
                group.add(tableName.clone({
                    name: 'table-guest',
                    x: options.x,
                    y: options.y = options.y + this.options.textOptions.height,
                    text: diningTable.customerName,
                    fontSize: 12,
                }))
            }

            group.add(tableName.clone({
                name: 'table-description',
                x: options.x,
                y: options.y + this.options.textOptions.height,
                text: diningTable.description,
                fontSize: 12,
            }))

            tableName.on('dblclick', (event) => this.onDoubleClickControl(event))

            return tableName
        }

        createTable(diningTable, group) {
            const options = Object.assign({}, diningTable.shapeLayout, {
                name: 'table-top',
                fill: diningTable.tableColor ?? this.options.tableColor,
                stroke: diningTable.seatColor ?? this.options.seatColor,
                strokeWidth: 1,
            })
            let table

            if (diningTable.shape === 'round') {
                table = new Konva.Circle(options)

                this.createRoundSeats(diningTable, group)
            } else {
                table = new Konva.Rect(options)

                this.createRectSeats(diningTable, group)
            }

            table.id(diningTable.id)
            group.add(table)
            return table
        }

        createRectSeats(diningTable, group) {
            for (const position in diningTable.shapeLayout.seats) {
                const seatCapacity = diningTable.shapeLayout.seats[position]

                for (let count = 1; count <= seatCapacity; count++) {
                    const options = {
                        name: 'table-seat',
                        x: 0,
                        y: 0,
                        width: this.options.seatWidth,
                        height: this.options.seatWidth,
                        fill: diningTable.seatColor ?? this.options.seatColor,
                        cornerRadius: 4,
                    }

                    switch (position) {
                        case 'top':
                            options.x = this.options.tableLayoutPadding + this.options.tableHorizontalPadding
                            if (count > 1)
                                options.x += (this.options.seatWidth + this.options.seatSpacing) * (count - 1)
                            break
                        case 'right':
                            options.y = 30
                            options.x = diningTable.shapeLayout.width - (this.options.tableLayoutPadding * 2)
                            break
                        case 'bottom':
                            options.y = (diningTable.shapeLayout.height + (this.options.tableLayoutPadding * 2)) - this.options.seatWidth
                            options.x = this.options.tableLayoutPadding + this.options.tableHorizontalPadding
                            if (count > 1)
                                options.x += (this.options.seatWidth + this.options.seatSpacing) * (count - 1)
                            break
                        case 'left':
                            options.y = 30
                            break
                    }

                    group.add(new Konva.Rect(options))
                }
            }
        }

        createRoundSeats(diningTable, group) {
            for (const position in diningTable.shapeLayout.seats) {
                const seatCapacity = diningTable.shapeLayout.seats[position],
                    degree = 360 / seatCapacity

                for (let count = 1; count <= seatCapacity; count++) {
                    const angle = degree * count,
                        radian = angle * (Math.PI / 180)

                    group.add(new Konva.Circle({
                        name: 'table-seat',
                        x: ((diningTable.shapeLayout.radius - this.options.tableLayoutPadding) * Math.cos(radian)) + this.options.tableLayoutPadding,
                        y: ((diningTable.shapeLayout.radius - this.options.tableLayoutPadding) * Math.sin(radian)) + this.options.tableLayoutPadding,
                        radius: this.options.seatWidth / 2,
                        fill: diningTable.seatColor ?? this.options.seatColor,
                        angle: angle,
                    }))
                }
            }
        }

        zoomStage(event, action) {
            switch (action) {
                case 'in':
                    this.zoom += 0.1
                    break
                case 'out':
                    this.zoom -= 0.1
                    break
                case 'reset':
                    this.zoom = 1
                    break
            }

            this.stage.scaleX(this.zoom)
            this.stage.scaleY(this.zoom)

            this.saveState()
        }

        // EVENT HANDLERS
        // ============================

        onTabShown(event) {
            if (event.target.closest('[data-control="form-tabs"]'))
                this.initKonva()
        }

        onControlClick(event) {
            const controlEl = event.target.closest('[data-floor-planner-control]')
            if (!controlEl || !this.el.contains(controlEl) || !this.stage)
                return

            switch (controlEl.dataset.floorPlannerControl) {
                case 'zoom-in':
                    this.zoomStage(event, 'in')
                    break
                case 'zoom-out':
                    this.zoomStage(event, 'out')
                    break
                case 'zoom-reset':
                    this.zoomStage(event, 'reset')
                    break
                case 'add-item':
                    this.openItemEditor()
                    break
            }
        }

        openItemEditor(recordId) {
            if (!this.options.itemConnectorWidgetAlias)
                return

            new ti.recordEditor.modal({
                alias: this.options.itemConnectorWidgetAlias,
                recordId: recordId,
                onSave: function () {
                    this.hide()
                    // Redraw the canvas with the new or updated item
                    window.location.reload()
                },
            })
        }

        onDoubleClickItem(event) {
            const itemId = event.target.getAttr('itemId')
            if (this.options.previewMode || !itemId)
                return

            this.openItemEditor(itemId)
        }

        onItemTransformEnd(event) {
            const group = event.target,
                shape = group.findOne('.item-shape'),
                label = group.findOne('.item-label'),
                width = Math.max(10, Math.round(shape.getAttr('itemWidth') * group.scaleX())),
                height = Math.max(10, Math.round(shape.getAttr('itemHeight') * group.scaleY()))

            // Bake the scale into the item size so stored width/height match what's drawn
            group.scale({x: 1, y: 1})
            shape.setAttrs({itemWidth: width, itemHeight: height})

            if (shape.getClassName() === 'Ellipse') {
                shape.setAttrs({x: width / 2, y: height / 2, radiusX: width / 2, radiusY: height / 2})
            } else {
                shape.setAttrs({width: width, height: height})
            }

            label.setAttrs({width: width, y: (height / 2) - (this.options.textOptions.height / 2)})

            this.saveState()
        }

        onDoubleClickControl(event) {
            const className = event.target.getClassName(),
                connectorWidgetAlias = this.options.connectorWidgetAlias

            if (className !== 'Text' || !connectorWidgetAlias)
                return

            new ti.recordEditor.modal({
                alias: connectorWidgetAlias,
                recordId: event.target.getAttr('id'),
                onSave: function () {
                    this.hide()
                },
            })
        }

        onClickStage(event) {
            if (event.target.getType() === 'Stage' && this.transformer) {
                this.transformer.detach()
            }
        }

        onClickShape(event) {
            if (!this.options.previewMode) {
                event.target.getParent().moveToTop()

                if (this.transformer) this.transformer.detach()

                const node = event.target.getParent(),
                    transformerOptions = Object.assign({}, this.options.transformerOptions, {
                        resizeEnabled: !!node.getAttr('isItem'),
                    })

                this.transformer = new Konva.Transformer(transformerOptions)
                this.transformer.nodes([node])
                this.layer.add(this.transformer)
            }
        }
    }

    FloorPlanner.DEFAULTS = {
        alias: undefined,
        canvasSelector: '[data-floor-planner-canvas]',
        dataInputSelector: '[data-floor-planner-input]',
        connectorWidgetAlias: undefined,
        itemConnectorWidgetAlias: undefined,
        diningItems: [],
        previewMode: false,
        diningTables: {},
        canvasWidth: 1200,
        canvasHeight: 600,
        seatWidth: 40,
        seatSpacing: 20,
        tableColor: '#D2D4DF',
        seatColor: '#9194A6',
        itemColor: '#F1F1F4',
        itemStrokeColor: '#9194A6',
        tableHorizontalPadding: 30,
        tableVerticalPadding: 20,
        tableLayoutPadding: 10,
        transformerOptions: {
            resizeEnabled: false,
            rotateAnchorOffset: 20,
            anchorStrokeWidth: 2,
            borderStrokeWidth: 2,
            padding: 3,
        },
        textOptions: {
            fontSize: 15,
            fontFamily: undefined,
            fill: undefined,
            height: 20,
            padding: 10,
            align: 'center',
            verticalAlign: 'middle',
            wrap: 'none',
            ellipsis: true,
        },
    }

    // INITIALIZATION
    // ============================

    ti.widget('floorPlanner', FloorPlanner, {selector: '[data-control="floorplanner"]'})
})();
